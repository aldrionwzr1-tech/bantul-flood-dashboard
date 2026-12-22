<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Kontrak API peta curah hujan per Kalurahan (observasi stasiun resmi).
 * Tidak memakai tabel, service, atau endpoint IDW.
 */
class RainfallKalurahanEndpointTest extends TestCase
{
    private function collection(?int $tahun = null): array
    {
        $url = '/api/analytics/rainfall-kalurahan'.($tahun !== null ? '?tahun='.$tahun : '');

        return $this->getJson($url)->assertOk()->json();
    }

    private function feature(array $collection, string $namaKalurahan): array
    {
        foreach ($collection['features'] as $feature) {
            if ($feature['properties']['nama_kalurahan'] === $namaKalurahan) {
                return $feature;
            }
        }

        $this->fail("Kalurahan {$namaKalurahan} tidak ditemukan pada respons.");
    }

    public static function yearCoverageProvider(): array
    {
        return [
            '2021' => [2021, 8, 67],
            '2022' => [2022, 8, 67],
            '2023' => [2023, 8, 67],
            '2024' => [2024, 8, 67],
            '2025' => [2025, 7, 68],
        ];
    }

    public function test_endpoint_geojson_mengembalikan_http_200_dan_75_fitur(): void
    {
        $response = $this->getJson('/api/analytics/rainfall-kalurahan?tahun=2025')->assertOk();
        $json = $response->json();

        $this->assertSame('FeatureCollection', $json['type']);
        $this->assertCount(75, $json['features']);
        $this->assertSame(75, $json['meta']['kalurahan_total']);
    }

    public function test_seluruh_kode_kalurahan_unik(): void
    {
        $codes = array_map(
            fn (array $feature): string => $feature['properties']['kode_kalurahan'],
            $this->collection(2025)['features']
        );

        $this->assertCount(75, $codes);
        $this->assertCount(75, array_unique($codes));
    }

    public function test_geometri_valid_tidak_kosong_dan_ber_crs_4326(): void
    {
        $json = $this->collection(2025);
        $this->assertSame('EPSG:4326', $json['meta']['crs']);

        $minLng = INF;
        $maxLng = -INF;
        $minLat = INF;
        $maxLat = -INF;

        foreach ($json['features'] as $feature) {
            $geometry = $feature['geometry'];
            $this->assertSame('MultiPolygon', $geometry['type']);
            $this->assertNotEmpty($geometry['coordinates']);

            foreach ($geometry['coordinates'] as $rings) {
                $this->assertNotEmpty($rings);
                foreach ($rings as $ring) {
                    $this->assertGreaterThanOrEqual(4, count($ring));
                    foreach ($ring as $point) {
                        $this->assertCount(2, $point);
                        $minLng = min($minLng, $point[0]);
                        $maxLng = max($maxLng, $point[0]);
                        $minLat = min($minLat, $point[1]);
                        $maxLat = max($maxLat, $point[1]);
                    }
                }
            }
        }

        $this->assertGreaterThan(109.0, $minLng, 'Longitude di luar Bantul.');
        $this->assertLessThan(111.5, $maxLng, 'Longitude di luar Bantul.');
        $this->assertGreaterThan(-8.5, $minLat, 'Latitude di luar Bantul.');
        $this->assertLessThan(-7.0, $maxLat, 'Latitude di luar Bantul.');
    }

    #[DataProvider('yearCoverageProvider')]
    public function test_cakupan_per_tahun(int $tahun, int $observed, int $noData): void
    {
        $json = $this->collection($tahun);
        $statuses = array_count_values(array_map(
            fn (array $feature): string => $feature['properties']['status'],
            $json['features']
        ));

        $this->assertSame($observed, $statuses['OBSERVED'] ?? 0);
        $this->assertSame($noData, $statuses['NO_DATA'] ?? 0);
        $this->assertSame($observed, $json['meta']['kalurahan_berdata']);
        $this->assertSame($noData, $json['meta']['kalurahan_no_data']);
    }

    public function test_argodadi_2025_no_data_tetapi_stasiun_sedayu_tetap_terpetakan(): void
    {
        $argodadi = $this->feature($this->collection(2025), 'Argodadi')['properties'];

        $this->assertSame('NO_DATA', $argodadi['status']);
        $this->assertNull($argodadi['curah_hujan_mm']);
        $this->assertSame(0, $argodadi['jumlah_stasiun']);
        $this->assertSame([], $argodadi['stasiun']);
        $this->assertSame(['Stasiun Sedayu'], $argodadi['stasiun_terpetakan']);
        $this->assertSame(4, $argodadi['kelengkapan_tahun']);
    }

    public function test_argodadi_2024_observed(): void
    {
        $argodadi = $this->feature($this->collection(2024), 'Argodadi')['properties'];

        $this->assertSame('OBSERVED', $argodadi['status']);
        $this->assertEqualsWithDelta(1896.6, $argodadi['curah_hujan_mm'], 0.001);
        $this->assertSame(1, $argodadi['jumlah_stasiun']);
        $this->assertSame(['Stasiun Sedayu'], $argodadi['stasiun']);
    }

    public function test_kota_gede_tidak_disematkan_ke_kalurahan_mana_pun(): void
    {
        $json = $this->collection(2025);

        foreach ($json['features'] as $feature) {
            $properties = $feature['properties'];
            $this->assertNotContains('Stasiun Kota Gede', $properties['stasiun']);
            $this->assertNotContains('Stasiun Kota Gede', $properties['stasiun_terpetakan']);
        }
    }

    public function test_nilai_nol_tetap_valid_bukan_null(): void
    {
        $original = DB::table('fact_curah_hujan')
            ->where('id_data', '1.03.0019')
            ->where('tahun', 2021)
            ->where('jenis_periode', 'TAHUNAN')
            ->value('curah_hujan_mm');

        try {
            DB::table('fact_curah_hujan')
                ->where('id_data', '1.03.0019')
                ->where('tahun', 2021)
                ->where('jenis_periode', 'TAHUNAN')
                ->update(['curah_hujan_mm' => 0]);

            $terong = $this->feature($this->collection(2021), 'Terong')['properties'];

            $this->assertSame('OBSERVED', $terong['status']);
            $this->assertEqualsWithDelta(0.0, $terong['curah_hujan_mm'], 0.0001);
            $this->assertSame(1, $terong['jumlah_stasiun']);
        } finally {
            DB::table('fact_curah_hujan')
                ->where('id_data', '1.03.0019')
                ->where('tahun', 2021)
                ->where('jenis_periode', 'TAHUNAN')
                ->update(['curah_hujan_mm' => $original]);
        }
    }

    public static function invalidYearProvider(): array
    {
        return [
            'di bawah rentang' => ['2020'],
            'di atas rentang' => ['2026'],
            'bukan angka' => ['abc'],
        ];
    }

    #[DataProvider('invalidYearProvider')]
    public function test_tahun_tidak_valid_menghasilkan_422(string $tahun): void
    {
        $this->getJson('/api/analytics/rainfall-kalurahan?tahun='.$tahun)->assertStatus(422);
    }

    public function test_tanpa_parameter_mengembalikan_kontrak_multi_tahun(): void
    {
        $json = $this->collection();

        $this->assertSame(75, $json['meta']['kalurahan_total']);
        $this->assertSame(8, $json['meta']['kalurahan_observed']);
        $this->assertSame(59, $json['meta']['kalurahan_kapanewon_context']);
        $this->assertSame(8, $json['meta']['kalurahan_no_data']);
        $this->assertSame('2021–2025', $json['meta']['periode']);

        foreach ($json['features'] as $feature) {
            $this->assertArrayHasKey('periode', $feature['properties']);
            $this->assertArrayNotHasKey('tahun', $feature['properties']);
        }
    }

    public function test_tidak_ada_ketergantungan_pada_sistem_idw(): void
    {
        $files = [
            base_path('app/Services/RainfallKalurahanService.php'),
            base_path('app/Http/Controllers/RainfallKalurahanController.php'),
            base_path('routes/api.php'),
        ];
        $forbidden = [
            'FactCurahHujanInterpolasi',
            'fact_curah_hujan_interpolasi',
            'legacy_idw_area_estimates',
            'ImportIdwHistory',
            'getAreaRainfallEstimates',
            'getRainfallLayerFileInfo',
            'getRainfallLayerGeoJsonString',
            'rainfall_kalurahan.geojson',
        ];

        foreach ($files as $file) {
            $source = (string) file_get_contents($file);
            foreach ($forbidden as $token) {
                $this->assertStringNotContainsString($token, $source, basename($file)." masih memuat {$token}");
            }
        }

        // Endpoint IDW lama tetap mati.
        $this->get('/api/geospatial/layers/rainfall')->assertStatus(404);
    }

    public function test_endpoint_metadata_menghasilkan_cakupan_konsisten(): void
    {
        $meta = $this->getJson('/api/analytics/rainfall-kalurahan/meta')->assertOk()->json();

        $this->assertSame([2021, 2022, 2023, 2024, 2025], $meta['tahun_tersedia']);
        $this->assertSame(2025, $meta['tahun_default']);
        $this->assertSame(75, $meta['kalurahan_total']);
        $this->assertSame('mm/tahun', $meta['satuan']);
        $this->assertSame(9, $meta['stasiun_berkoordinat']);
        $this->assertSame(8, $meta['stasiun_dalam_kalurahan']);
        $this->assertSame(1, $meta['stasiun_di_luar_batas']);
        $this->assertCount(9, $meta['stasiun']);
        $this->assertSame([], $meta['klasifikasi']);

        $expected = [2021 => 8, 2022 => 8, 2023 => 8, 2024 => 8, 2025 => 7];
        foreach ($meta['per_tahun'] as $row) {
            $this->assertSame($expected[$row['tahun']], $row['kalurahan_berdata']);
            $this->assertSame(75, $row['kalurahan_berdata'] + $row['kalurahan_no_data']);
        }

        $kotaGede = collect($meta['stasiun'])->firstWhere('nama_stasiun', 'Stasiun Kota Gede');
        $this->assertNotNull($kotaGede);
        $this->assertNull($kotaGede['kalurahan']);
        $this->assertSame('VALID', $kotaGede['status_geometri']);
        $this->assertSame(4326, $kotaGede['srid']);

        $dlingo = collect($meta['stasiun'])->firstWhere('nama_stasiun', 'Stasiun Dlingo');
        $this->assertSame('Terong', $dlingo['kalurahan']);
        $this->assertSame('Dlingo', $dlingo['kapanewon']);

        $notes = implode(' | ', $meta['catatan_kualitas']);
        foreach (['8/75', '7/75', 'Kota Gede', 'Sedayu', '2023', 'NULL', 'Gedongan', 'id_data', 'Tiga belas'] as $expectedNote) {
            $this->assertStringContainsString($expectedNote, $notes);
        }
    }
}
