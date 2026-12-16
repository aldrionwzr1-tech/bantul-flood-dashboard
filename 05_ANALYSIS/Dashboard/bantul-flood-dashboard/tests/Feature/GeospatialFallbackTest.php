<?php

namespace Tests\Feature;

use App\Services\FloodRiskService;
use App\Services\RainfallStationService;
use App\Services\VulnerableSettlementService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Regresi Tahap P11J: urutan fallback geospatial
 * storage -> resources/data/geospatial -> 05_ANALYSIS/Geospatial.
 */
class GeospatialFallbackTest extends TestCase
{
    private string $baseDir;

    private string $storageDir;

    private string $fallbackDir;

    private string $analysisDir;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        $this->baseDir = sys_get_temp_dir().'/bantul_fallback_'.uniqid();
        $this->storageDir = $this->baseDir.'/storage';
        $this->fallbackDir = $this->baseDir.'/fallback';
        $this->analysisDir = $this->baseDir.'/analysis';
        foreach ([$this->storageDir, $this->fallbackDir, $this->analysisDir] as $dir) {
            mkdir($dir, 0777, true);
        }

        config(['bantul.geospatial_fallback_dir' => $this->fallbackDir]);

        // Memaksa jalur WFS (isHttpFaking) dan mensimulasikan kegagalan API.
        Http::fake(['*' => Http::response('Server Error', 500)]);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->analysisDir.'/Geospatial')) {
            foreach (glob($this->analysisDir.'/Geospatial/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($this->analysisDir.'/Geospatial');
        }
        foreach ([$this->storageDir, $this->fallbackDir, $this->analysisDir] as $dir) {
            foreach (glob($dir.'/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($dir);
        }
        @rmdir($this->baseDir);
        Cache::flush();
        parent::tearDown();
    }

    private function riskService(): FloodRiskService
    {
        return new FloodRiskService(null, 2, 0, $this->analysisDir, $this->storageDir);
    }

    private function stationService(): RainfallStationService
    {
        return new RainfallStationService(null, 2, 0, $this->analysisDir, $this->storageDir);
    }

    private function settlementService(): VulnerableSettlementService
    {
        return new VulnerableSettlementService(null, null, 2, 0, $this->analysisDir, $this->storageDir);
    }

    private function copyBaseline(string $target, array $names): void
    {
        foreach ($names as $name) {
            copy(resource_path('data/geospatial/'.$name), $target.'/'.$name);
        }
    }

    private function writeMarker(string $path, string $marker, array $props = []): void
    {
        file_put_contents($path, json_encode([
            'type' => 'FeatureCollection',
            'features' => [[
                'type' => 'Feature',
                'properties' => array_merge(['marker' => $marker], $props),
                'geometry' => ['type' => 'Point', 'coordinates' => [110.3, -7.9]],
            ]],
        ]));
    }

    private function assertSettlementYears(array $geoJson): void
    {
        $this->assertNotEmpty($geoJson['features']);
        foreach ($geoJson['features'] as $feature) {
            foreach (['wilayah', 'namobj', 'objectid'] as $prop) {
                $this->assertArrayHasKey($prop, $feature['properties']);
            }
            for ($year = 2016; $year <= 2024; $year++) {
                $this->assertArrayHasKey("tahun_{$year}", $feature['properties'], "tahun_{$year} wajib ada.");
            }
        }
    }

    public function test_storage_is_prioritized_over_new_fallback(): void
    {
        $this->writeMarker($this->storageDir.'/risk_flood_zones.geojson', 'storage');
        $this->writeMarker($this->fallbackDir.'/risk_flood_zones.geojson', 'fallback');

        $geo = $this->riskService()->getGeoJson(true);

        $this->assertSame('storage', $geo['features'][0]['properties']['marker']);
    }

    public function test_new_fallback_is_used_when_storage_missing_and_wfs_fails(): void
    {
        $names = [
            'risk_flood_zones.geojson',
            'rainfall_stations.geojson',
            'settlement_kalurahan_2023.geojson',
            'settlement_kapanewon_2023.geojson',
        ];
        $this->copyBaseline($this->fallbackDir, $names);
        $this->assertSame($this->fallbackDir, config('bantul.geospatial_fallback_dir'));

        $risk = $this->riskService()->getGeoJson(true);
        $this->assertCount(249, $risk['features']);

        $stations = $this->stationService()->getStationsGeoJson(true);
        $this->assertCount(9, $stations['features']);
        $this->assertArrayHasKey('namobj', $stations['features'][0]['properties']);

        $settlement = $this->settlementService();
        $kalurahan = $settlement->getKalurahanGeoJson(true);
        $kapanewon = $settlement->getKapanewonGeoJson(true);

        $this->assertCount(75, $kalurahan['features']);
        $this->assertCount(17, $kapanewon['features']);
        $this->assertSettlementYears($kalurahan);
        $this->assertSettlementYears($kapanewon);
    }

    public function test_legacy_analysis_fallback_still_used_as_last_file_candidate(): void
    {
        @mkdir($this->analysisDir.'/Geospatial', 0777, true);
        $this->writeMarker($this->analysisDir.'/Geospatial/risk_flood_zones.geojson', 'analysis');

        $geo = $this->riskService()->getGeoJson(true);

        $this->assertSame('analysis', $geo['features'][0]['properties']['marker']);
    }

    public function test_all_fallbacks_unavailable_returns_empty_gracefully(): void
    {
        $risk = $this->riskService()->getGeoJson(true);
        $this->assertSame('FeatureCollection', $risk['type']);
        $this->assertSame([], $risk['features']);

        $stations = $this->stationService()->getStationsGeoJson(true);
        $this->assertSame('FeatureCollection', $stations['type']);
        $this->assertSame([], $stations['features']);

        $settlement = $this->settlementService();
        $kalurahan = $settlement->getKalurahanGeoJson(true);
        $kapanewon = $settlement->getKapanewonGeoJson(true);
        $this->assertSame([], $kalurahan['features']);
        $this->assertSame([], $kapanewon['features']);
    }
}
