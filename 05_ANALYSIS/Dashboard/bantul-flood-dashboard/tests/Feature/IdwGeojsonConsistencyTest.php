<?php

namespace Tests\Feature;

use App\Models\FactCurahHujanInterpolasi;
use App\Services\RainfallDataService;
use Tests\TestCase;

/**
 * Migrasi 2H.9D: integritas arsip IDW diuji langsung dari database/berkas.
 * Metode pembacaan IDW pada RainfallDataService sudah dihapus.
 */
class IdwGeojsonConsistencyTest extends TestCase
{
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
        file_put_contents($path, json_encode([
            'type' => 'FeatureCollection',
            'features' => [[
                'type' => 'Feature',
                'properties' => ['wilayah' => 'Bantul', 'tahun' => $tahun, 'status_data' => $status, 'curah_hujan_mm' => 2000.0],
                'geometry' => ['type' => 'Point', 'coordinates' => [110.3, -7.9]],
            ]],
        ]));
    }

    private function removeAllIdwGeoJson(): void
    {
        foreach (glob(storage_path('app/geospatial').'/rainfall_kalurahan*.geojson') ?: [] as $path) {
            @unlink($path);
        }
    }

    public function test_idw_archive_keeps_distinct_years_in_database_and_files(): void
    {
        FactCurahHujanInterpolasi::query()->delete();
        $this->createEstimate(2025, 'ESTIMASI_SPASIAL_TIDAK_RESMI', 2100.0);
        $this->createEstimate(2026, 'ESTIMASI_SPASIAL_TIDAK_RESMI', 2300.0);

        $dir = storage_path('app/geospatial');
        $this->removeAllIdwGeoJson();
        $this->writeGeoJson($dir.'/rainfall_kalurahan_2025.geojson', 2025, 'ESTIMASI_SPASIAL_TIDAK_RESMI');
        $this->writeGeoJson($dir.'/rainfall_kalurahan_2026.geojson', 2026, 'ESTIMASI_SPASIAL_TIDAK_RESMI');

        $this->assertSame(
            [2025, 2026],
            FactCurahHujanInterpolasi::query()->orderBy('tahun')->pluck('tahun')->unique()->values()->all()
        );

        foreach ([2025, 2026] as $year) {
            $data = json_decode((string) file_get_contents($dir."/rainfall_kalurahan_{$year}.geojson"), true);
            $this->assertSame($year, (int) $data['features'][0]['properties']['tahun']);
        }
    }

    public function test_idw_read_methods_are_removed_from_service(): void
    {
        $service = app(RainfallDataService::class);

        $this->assertFalse(method_exists($service, 'getAreaRainfallEstimates'));
        $this->assertFalse(method_exists($service, 'getRainfallLayerFileInfo'));
        $this->assertFalse(method_exists($service, 'getRainfallLayerGeoJsonString'));
    }

    public function test_dashboard_does_not_expose_idw_layer(): void
    {
        $res = $this->getJson('/api/geospatial/layers')->assertStatus(200);
        $this->assertNull($res->json('layers.rainfall'));

        $this->get('/api/geospatial/layers/rainfall')->assertStatus(404);
    }
}
