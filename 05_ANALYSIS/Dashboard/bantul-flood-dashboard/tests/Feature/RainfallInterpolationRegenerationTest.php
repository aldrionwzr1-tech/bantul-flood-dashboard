<?php

namespace Tests\Feature;

use App\Services\RainfallDataService;
use App\Services\RainfallInterpolationService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RainfallInterpolationRegenerationTest extends TestCase
{
    private string $tempGeoDir;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        $this->tempGeoDir = sys_get_temp_dir().'/bantul_idw_regen_'.uniqid();
        @mkdir($this->tempGeoDir, 0755, true);

        $this->app->singleton(RainfallInterpolationService::class, fn ($app) => new RainfallInterpolationService(
            $app->make(RainfallDataService::class),
            $app->make(\App\Services\RainfallStationService::class),
            $app->make(\App\Services\VulnerableSettlementService::class),
            $this->tempGeoDir
        ));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->tempGeoDir.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->tempGeoDir);
        parent::tearDown();
    }

    public function test_interpolated_db_and_geojson_2025_are_consistent_and_within_annual_bounds(): void
    {
        $res = app(RainfallInterpolationService::class)->generateInterpolation(2025);
        $this->assertTrue($res['success']);
        $this->assertSame(2025, $res['year']);
        $this->assertSame(8, $res['station_count']);
        $this->assertSame(75, $res['kalurahan_count']);
        $this->assertSame(17, $res['kapanewon_count']);

        $dbRows = DB::table('fact_curah_hujan_interpolasi')
            ->where('tahun', 2025)
            ->get();

        $this->assertCount(92, $dbRows);

        $kalRows = $dbRows->where('tingkat_wilayah', 'KALURAHAN');
        $kapRows = $dbRows->where('tingkat_wilayah', 'KAPANEWON');
        $this->assertCount(75, $kalRows);
        $this->assertCount(17, $kapRows);

        $seenKeys = [];
        foreach ($dbRows as $row) {
            $key = $row->tingkat_wilayah.'|'.strtolower(trim((string) $row->wilayah)).'|'.$row->tahun;
            $this->assertArrayNotHasKey($key, $seenKeys, "Duplikasi terdeteksi pada {$key}");
            $seenKeys[$key] = true;

            $val = (float) $row->curah_hujan_estimasi_mm;
            $this->assertGreaterThanOrEqual(2278.70, $val);
            $this->assertLessThanOrEqual(2921.90, $val);
            $this->assertSame(8, (int) $row->jumlah_stasiun_pengamat);
            $this->assertSame('ESTIMASI_SPASIAL_TIDAK_RESMI', (string) $row->status_estimasi);
        }

        $geoPath = $this->tempGeoDir.'/rainfall_kalurahan.geojson';
        $this->assertFileExists($geoPath);

        $geo = json_decode((string) file_get_contents($geoPath), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('FeatureCollection', $geo['type']);
        $this->assertCount(75, $geo['features']);

        $geoMap = [];
        foreach ($geo['features'] as $feature) {
            $this->assertIsArray($feature['geometry'] ?? null);
            $this->assertNotEmpty($feature['geometry']['coordinates'] ?? null);
            $props = $feature['properties'] ?? [];
            $this->assertSame(2025, (int) ($props['tahun'] ?? 0));
            $this->assertSame('ESTIMASI_SPASIAL_TIDAK_RESMI', (string) ($props['status_data'] ?? ''));
            $wil = strtolower(trim((string) ($props['wilayah'] ?? '')));
            $geoMap[$wil] = (float) $props['curah_hujan_mm'];
        }

        foreach ($kalRows as $kalRow) {
            $wil = strtolower(trim((string) $kalRow->wilayah));
            $this->assertArrayHasKey($wil, $geoMap);
            $this->assertEqualsWithDelta((float) $kalRow->curah_hujan_estimasi_mm, $geoMap[$wil], 0.01);
        }

        $estimates2025 = array_values(array_filter(
            app(RainfallDataService::class)->getAreaRainfallEstimates(),
            static fn (array $e): bool => (int) ($e['tahun'] ?? 0) === 2025
        ));
        $this->assertCount(92, $estimates2025);
        $this->assertSame(2025, (int) $estimates2025[0]['tahun']);
        $this->assertGreaterThanOrEqual(2278.70, (float) $estimates2025[0]['curah_hujan_estimasi_mm']);
    }
}
