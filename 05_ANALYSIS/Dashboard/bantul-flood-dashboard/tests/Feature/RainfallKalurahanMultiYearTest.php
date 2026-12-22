<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Kontrak multi-tahun layer curah hujan per Kalurahan (Tahap 4G).
 * OBSERVED = stasiun di dalam Kalurahan; KAPANEWON_CONTEXT = agregasi Kapanewon induk.
 */
class RainfallKalurahanMultiYearTest extends TestCase
{
    private const DIRECT_KALURAHAN = [
        'Bangunharjo', 'Tirtonirmolo', 'Caturharjo', 'Trimulyo',
        'Srimulyo', 'Srihardono', 'Terong', 'Argodadi',
    ];

    private function collection(): array
    {
        return $this->getJson('/api/analytics/rainfall-kalurahan')->assertOk()->json();
    }

    private function feature(array $collection, string $namaKalurahan): array
    {
        foreach ($collection['features'] as $feature) {
            if ($feature['properties']['nama_kalurahan'] === $namaKalurahan) {
                return $feature['properties'];
            }
        }

        $this->fail("Kalurahan {$namaKalurahan} tidak ditemukan.");
    }

    public function test_75_fitur_dengan_kode_kalurahan_unik(): void
    {
        $collection = $this->collection();
        $codes = array_map(fn (array $f): string => $f['properties']['kode_kalurahan'], $collection['features']);

        $this->assertCount(75, $collection['features']);
        $this->assertCount(75, array_unique($codes));
    }

    public function test_meta_menghitung_status_secara_dinamis(): void
    {
        $meta = $this->collection()['meta'];

        $this->assertSame(75, $meta['kalurahan_total']);
        $this->assertSame(8, $meta['kalurahan_observed']);
        $this->assertSame(59, $meta['kalurahan_kapanewon_context']);
        $this->assertSame(8, $meta['kalurahan_no_data']);
        $this->assertSame(
            $meta['kalurahan_total'],
            $meta['kalurahan_observed'] + $meta['kalurahan_kapanewon_context'] + $meta['kalurahan_no_data']
        );
    }

    public function test_delapan_kalurahan_observasi_langsung(): void
    {
        $collection = $this->collection();

        foreach (self::DIRECT_KALURAHAN as $nama) {
            $properties = $this->feature($collection, $nama);
            $this->assertSame('OBSERVED', $properties['status'], $nama);
            $this->assertNotNull($properties['curah_hujan_mm'], $nama);
            $this->assertGreaterThan(0, $properties['jumlah_tahun_valid'], $nama);
        }
    }

    public function test_konteks_kapanewon_seragam_dan_bukan_observasi_langsung(): void
    {
        $collection = $this->collection();

        $bambanglipuro = [];
        foreach (['Mulyodadi', 'Sidomulyo', 'Sumbermulyo'] as $nama) {
            $bambanglipuro[] = $this->feature($collection, $nama)['curah_hujan_mm'];
        }
        $this->assertCount(1, array_unique($bambanglipuro));

        $kasihanContext = [];
        foreach (['Bangunjiwo', 'Ngestiharjo', 'Tamantirto'] as $nama) {
            $properties = $this->feature($collection, $nama);
            $this->assertSame('KAPANEWON_CONTEXT', $properties['status'], $nama);
            $kasihanContext[] = $properties['curah_hujan_mm'];
        }
        $this->assertCount(1, array_unique($kasihanContext));

        $tirtonirmolo = $this->feature($collection, 'Tirtonirmolo');
        $this->assertSame('OBSERVED', $tirtonirmolo['status']);
        $this->assertNotEquals($kasihanContext[0], $tirtonirmolo['curah_hujan_mm']);
    }

    public function test_kapanewon_tanpa_observasi_menghasilkan_no_data(): void
    {
        $collection = $this->collection();
        $imogiri = array_filter(
            $collection['features'],
            fn (array $f): bool => $f['properties']['nama_kapanewon'] === 'Imogiri'
        );

        $this->assertCount(8, $imogiri);
        foreach ($imogiri as $feature) {
            $this->assertSame('NO_DATA', $feature['properties']['status']);
            $this->assertNull($feature['properties']['curah_hujan_mm']);
        }
    }

    public function test_argodadi_hanya_memakai_tahun_valid(): void
    {
        $argodadi = $this->feature($this->collection(), 'Argodadi');

        $this->assertSame('OBSERVED', $argodadi['status']);
        $this->assertSame('2021–2024', $argodadi['periode']);
        $this->assertSame(4, $argodadi['jumlah_tahun_valid']);
        $this->assertEqualsWithDelta(1835.28, $argodadi['curah_hujan_mm'], 0.01);
        $this->assertSame([2021, 2022, 2023, 2024], $argodadi['tahun_tersedia']);
        $this->assertNotEquals(1468.22, $argodadi['curah_hujan_mm'], 'Tahun 2025 tidak boleh dianggap 0.');
    }

    public function test_nilai_nol_tetap_valid(): void
    {
        $original = DB::table('fact_curah_hujan')
            ->where('id_data', '1.03.0019')->where('tahun', 2021)->where('jenis_periode', 'TAHUNAN')
            ->value('curah_hujan_mm');

        try {
            DB::table('fact_curah_hujan')
                ->where('id_data', '1.03.0019')->where('tahun', 2021)->where('jenis_periode', 'TAHUNAN')
                ->update(['curah_hujan_mm' => 0]);

            $terong = $this->feature($this->collection(), 'Terong');
            $expected = round((0 + 3232.8 + 1481.1 + 2313.1 + 2921.9) / 5, 2);

            $this->assertSame('OBSERVED', $terong['status']);
            $this->assertEqualsWithDelta($expected, $terong['curah_hujan_mm'], 0.01);
            $this->assertEqualsWithDelta(0.0, $terong['curah_hujan_min_mm'], 0.01);
        } finally {
            DB::table('fact_curah_hujan')
                ->where('id_data', '1.03.0019')->where('tahun', 2021)->where('jenis_periode', 'TAHUNAN')
                ->update(['curah_hujan_mm' => $original]);
        }
    }

    public function test_konteks_kapanewon_sama_dengan_kpi_rata_rata_halaman_curah_hujan(): void
    {
        $values = DB::table('fact_curah_hujan')
            ->whereIn('id_data', ['1.03.0009', '1.03.0018'])
            ->where('jenis_periode', 'TAHUNAN')
            ->whereNotNull('curah_hujan_mm')
            ->whereRaw("lower(status_data) <> 'tidakada'")
            ->pluck('curah_hujan_mm')
            ->map(fn ($value): float => (float) $value);

        $expected = round($values->avg(), 2);
        $actual = $this->feature($this->collection(), 'Bangunjiwo')['curah_hujan_mm'];

        $this->assertEqualsWithDelta($expected, $actual, 0.01);
    }

    public function test_metadata_ringkasan_multi_tahun(): void
    {
        $meta = $this->getJson('/api/analytics/rainfall-kalurahan/meta')->assertOk()->json();

        $this->assertSame('2021–2025', $meta['periode_multi_tahun']);
        $this->assertSame(8, $meta['ringkasan_multi_tahun']['kalurahan_observed']);
        $this->assertSame(59, $meta['ringkasan_multi_tahun']['kalurahan_kapanewon_context']);
        $this->assertSame(8, $meta['ringkasan_multi_tahun']['kalurahan_no_data']);
        $this->assertCount(16, $meta['ringkasan_multi_tahun']['kapanewon_context']);
    }

    public function test_tidak_ada_interpolasi_atau_dependensi_idw(): void
    {
        $sources = '';
        foreach ([
            base_path('app/Services/RainfallKalurahanService.php'),
            base_path('app/Http/Controllers/RainfallKalurahanController.php'),
        ] as $file) {
            $sources .= file_get_contents($file);
        }

        foreach (['FactCurahHujanInterpolasi', 'fact_curah_hujan_interpolasi', 'legacy_idw_area_estimates', 'getIdw', 'nearest'] as $token) {
            $this->assertStringNotContainsString($token, $sources, $token);
        }
    }
}
