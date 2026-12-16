<?php

namespace Tests\Feature;

use App\Models\FactCurahHujanInterpolasi;
use App\Services\RainfallDataService;
use Tests\TestCase;

/**
 * Regresi Tahap 5.3B5B: metadata IDW dan berkas GeoJSON harus merujuk tahun yang sama.
 */
class IdwGeojsonConsistencyTest extends TestCase
{
    private const STATUS_FULL = 'ESTIMASI_SPASIAL_TIDAK_RESMI';

    private const STATUS_PARTIAL = 'ESTIMASI_SPASIAL_PARSIAL';

    /** @var array<string, string> */
    private array $fileBackups = [];

    protected function setUp(): void
    {
        parent::setUp();

        $dir = storage_path('app/geospatial');
        foreach (glob($dir.'/rainfall_kalurahan*.geojson') ?: [] as $path) {
            $this->fileBackups[$path] = (string) file_get_contents($path);
        }
    }

    protected function tearDown(): void
    {
        $dir = storage_path('app/geospatial');

        foreach (glob($dir.'/rainfall_kalurahan*.geojson') ?: [] as $path) {
            if (! array_key_exists($path, $this->fileBackups)) {
                @unlink($path);
            }
        }
        foreach ($this->fileBackups as $path => $content) {
            file_put_contents($path, $content);
        }

        app(RainfallDataService::class)->clearCache();
        parent::tearDown();
    }

    private function createEstimate(int $tahun, string $status, float $mm, int $stations = 8): void
    {
        FactCurahHujanInterpolasi::create([
            'tingkat_wilayah' => 'KALURAHAN',
            'wilayah' => 'Bantul',
            'kecamatan' => 'Bantul',
            'tahun' => $tahun,
            'curah_hujan_estimasi_mm' => $mm,
            'jarak_stasiun_terdekat_km' => 1.25,
            'jumlah_stasiun_pengamat' => $stations,
            'metode_estimasi' => 'IDW_POWER_2_TITIK_REPRESENTATIF',
            'status_estimasi' => $status,
            'generated_at' => $tahun.'-01-10 08:00:00',
        ]);
    }

    private function writeGeoJson(string $path, int $tahun, string $status): void
    {
        $feature = [
            'type' => 'Feature',
            'properties' => [
                'wilayah' => 'Bantul',
                'tahun' => $tahun,
                'status_data' => $status,
                'curah_hujan_mm' => 2000.0,
            ],
            'geometry' => ['type' => 'Point', 'coordinates' => [110.3, -7.9]],
        ];

        file_put_contents($path, json_encode([
            'type' => 'FeatureCollection',
            'features' => [$feature],
        ]));
    }

    private function removeAllIdwGeoJson(): void
    {
        foreach (glob(storage_path('app/geospatial').'/rainfall_kalurahan*.geojson') ?: [] as $path) {
            @unlink($path);
        }
    }

    public function test_full_year_geojson_is_served_when_full_and_partial_years_coexist(): void
    {
        FactCurahHujanInterpolasi::query()->delete();
        $this->createEstimate(2025, self::STATUS_FULL, 2100.0, 8);
        $this->createEstimate(2026, self::STATUS_PARTIAL, 900.0, 3);

        $dir = storage_path('app/geospatial');
        $this->removeAllIdwGeoJson();
        $this->writeGeoJson($dir.'/rainfall_kalurahan_2025.geojson', 2025, self::STATUS_FULL);
        $this->writeGeoJson($dir.'/rainfall_kalurahan_2026.geojson', 2026, 'PARTIAL');
        // Legacy sengaja berisi tahun parsial: tidak boleh menang atas metadata tahun penuh.
        $this->writeGeoJson($dir.'/rainfall_kalurahan.geojson', 2026, 'PARTIAL');

        $info = app(RainfallDataService::class)->getRainfallLayerFileInfo();
        $this->assertTrue($info['available']);
        $this->assertSame(2025, $info['tahun']);
        $this->assertFalse($info['is_partial']);

        $served = json_decode(app(RainfallDataService::class)->getRainfallLayerGeoJsonString(), true);
        $this->assertSame(2025, (int) $served['features'][0]['properties']['tahun']);
        $this->assertSame(self::STATUS_FULL, $served['features'][0]['properties']['status_data']);
    }

    public function test_partial_year_is_served_when_no_full_year_exists(): void
    {
        FactCurahHujanInterpolasi::query()->delete();
        $this->createEstimate(2026, self::STATUS_PARTIAL, 900.0, 3);

        $dir = storage_path('app/geospatial');
        $this->removeAllIdwGeoJson();
        $this->writeGeoJson($dir.'/rainfall_kalurahan.geojson', 2026, 'PARTIAL');

        $info = app(RainfallDataService::class)->getRainfallLayerFileInfo();
        $this->assertTrue($info['available']);
        $this->assertSame(2026, $info['tahun']);
        $this->assertTrue($info['is_partial']);

        $served = json_decode(app(RainfallDataService::class)->getRainfallLayerGeoJsonString(), true);
        $this->assertSame(2026, (int) $served['features'][0]['properties']['tahun']);
        $this->assertSame('PARTIAL', $served['features'][0]['properties']['status_data']);
    }

    public function test_metadata_and_geojson_mismatch_yields_empty_state(): void
    {
        FactCurahHujanInterpolasi::query()->delete();
        $this->createEstimate(2025, self::STATUS_FULL, 2100.0, 8);

        $dir = storage_path('app/geospatial');
        $this->removeAllIdwGeoJson();
        // Hanya tersedia berkas tahun parsial 2026, sedangkan metadata utama 2025 penuh.
        $this->writeGeoJson($dir.'/rainfall_kalurahan.geojson', 2026, 'PARTIAL');

        $info = app(RainfallDataService::class)->getRainfallLayerFileInfo();
        $this->assertFalse($info['available']);
        $this->assertNull($info['tahun']);

        $served = json_decode(app(RainfallDataService::class)->getRainfallLayerGeoJsonString(), true);
        $this->assertSame([], $served['features']);
        $this->assertFalse($served['metadata']['available']);

        $res = $this->getJson('/api/geospatial/layers');
        $res->assertStatus(200);
        $this->assertSame('2025', $res->json('layers.rainfall.period'));
        $this->assertFalse($res->json('layers.rainfall.available'));
        $this->assertFalse($res->json('layers.rainfall.geojsonMatchesPeriod'));
        $this->assertNull($res->json('layers.rainfall.geojsonPeriod'));
        $this->assertSame('Peta IDW Tidak Tersedia', $res->json('layers.rainfall.statusLabel'));
    }

    public function test_no_idw_data_yields_unavailable_empty_state(): void
    {
        FactCurahHujanInterpolasi::query()->delete();
        $this->removeAllIdwGeoJson();

        $info = app(RainfallDataService::class)->getRainfallLayerFileInfo();
        $this->assertFalse($info['available']);
        $this->assertNull($info['tahun']);

        $served = json_decode(app(RainfallDataService::class)->getRainfallLayerGeoJsonString(), true);
        $this->assertSame([], $served['features']);

        $res = $this->getJson('/api/geospatial/layers');
        $res->assertStatus(200);
        $this->assertSame('Belum tersedia', $res->json('layers.rainfall.period'));
        $this->assertFalse($res->json('layers.rainfall.available'));
        $this->assertNull($res->json('layers.rainfall.geojsonPeriod'));
    }
}
