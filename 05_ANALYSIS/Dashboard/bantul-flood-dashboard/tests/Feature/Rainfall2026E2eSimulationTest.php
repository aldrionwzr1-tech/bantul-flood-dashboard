<?php

namespace Tests\Feature;

use App\Models\FactCurahHujan;
use App\Models\FactCurahHujanInterpolasi;
use App\Services\AppCycleSyncService;
use App\Services\RainfallDataService;
use App\Services\RainfallInterpolationService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Rainfall2026E2eSimulationTest extends TestCase
{

    private string $tempJsonDir;
    private string $tempStateFile;
    private ?string $backupSyncStatus = null;
    /** @var array<string, string> */
    private array $fileBackups = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        $this->tempJsonDir = sys_get_temp_dir().'/bantul_e2e_2026_json_'.uniqid();
        $this->tempStateFile = sys_get_temp_dir().'/bantul_e2e_2026_state_'.uniqid().'.json';
        @mkdir($this->tempJsonDir, 0755, true);

        $syncStatusPath = storage_path('app/rainfall_sync_status.json');
        if (is_file($syncStatusPath)) {
            $this->backupSyncStatus = (string) file_get_contents($syncStatusPath);
        }

        $geospatialDir = storage_path('app/geospatial');
        foreach (array_merge(
            glob($geospatialDir.'/rainfall_kalurahan*.geojson') ?: [],
            glob($geospatialDir.'/rainfall_area_estimates*.json') ?: []
        ) as $path) {
            $this->fileBackups[$path] = (string) file_get_contents($path);
        }

        // Prevent on-first-open from dispatching real background jobs during /api/dashboard
        $cycleService = new AppCycleSyncService($this->tempStateFile);
        $cycleService->markSyncCompleted([
            'status'           => 'SUCCESS',
            'synced_count'     => 22,
            'failed_count'     => 0,
            'total_indicators' => 22,
            'duration_sec'     => 1.0,
        ]);
        $this->app->singleton(AppCycleSyncService::class, fn () => $cycleService);
        $this->app->singleton(RainfallDataService::class, fn () => new RainfallDataService($this->tempJsonDir));
    }

    protected function tearDown(): void
    {
        if ($this->backupSyncStatus !== null) {
            file_put_contents(storage_path('app/rainfall_sync_status.json'), $this->backupSyncStatus, LOCK_EX);
        }

        $geospatialDir = storage_path('app/geospatial');
        foreach (array_merge(
            glob($geospatialDir.'/rainfall_kalurahan*.geojson') ?: [],
            glob($geospatialDir.'/rainfall_area_estimates*.json') ?: []
        ) as $path) {
            if (! array_key_exists($path, $this->fileBackups)) {
                @unlink($path);
            }
        }
        foreach ($this->fileBackups as $path => $content) {
            file_put_contents($path, $content, LOCK_EX);
        }
        if (is_file($this->tempStateFile)) {
            @unlink($this->tempStateFile);
        }
        if (is_dir($this->tempJsonDir)) {
            foreach (glob($this->tempJsonDir.'/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($this->tempJsonDir);
        }
        parent::tearDown();
    }

    public function test_e2e_2026_rainfall_flows_from_api_to_db_idw_and_dashboard_without_duplication(): void
    {
        $histBeforeCount = FactCurahHujan::whereBetween('tahun', [2021, 2025])->count();
        $hist2025Sample = FactCurahHujan::where('id_data', '1.03.0008')
            ->where('tahun', 2025)
            ->value('curah_hujan_mm');

        // Bangun Http::fake() dari fixture lokal resmi dengan tambahan tahun 2026
        Http::fake(function ($request) {
            $path = parse_url($request->url(), PHP_URL_PATH) ?: '';
            $idData = basename($path);
            $fixtureFile = storage_path('app/rainfall_api_json/'.str_replace('.', '_', $idData).'.json');

            $payload = json_decode((string) file_get_contents($fixtureFile), true, 512, JSON_THROW_ON_ERROR);
            foreach ($payload['data']['result'] as $idx => &$item) {
                if ($idData === '9.29.0009' && $idx === 0) {
                    // Simulasikan status 'tidakada' dengan raw '0,00' -> wajib menjadi NULL
                    $item['value'][] = ['year' => '2026', 'value' => '0,00', 'status' => 'tidakada'];
                } elseif ($idData === '1.03.0008' && $idx === 1) {
                    // Simulasikan nilai nol valid berstatus 'tetap' -> wajib menjadi 0.0 (bukan NULL)
                    $item['value'][] = ['year' => '2026', 'value' => '0,00', 'status' => 'tetap'];
                } elseif ($idx === 0) {
                    // Tahunan 2026 valid
                    $item['value'][] = ['year' => '2026', 'value' => '2.650,40', 'status' => 'sementara'];
                } else {
                    // Bulanan 2026 valid
                    $item['value'][] = ['year' => '2026', 'value' => '220,80', 'status' => 'sementara'];
                }
            }
            unset($item);

            return Http::response($payload, 200);
        });

        $rainfallService = app(RainfallDataService::class);
        $syncResult = $rainfallService->syncFromApi([
            'timeout'           => 10,
            'delay_ms'          => 0,
            'max_retries'       => 1,
            'max_total_seconds' => 150,
        ]);

        $this->assertSame('SUCCESS', $syncResult['status']);
        $this->assertSame(22, $syncResult['synced_count']);

        $count2026AfterFirst = FactCurahHujan::where('tahun', 2026)->count();
        $this->assertSame(286, $count2026AfterFirst, '22 indikator x 13 periode = 286 baris tahun 2026.');

        // Pastikan ulangi sinkronisasi tidak menduplikasi data
        $rainfallService->syncFromApi(['timeout' => 10, 'delay_ms' => 0, 'max_retries' => 1]);
        $this->assertSame($count2026AfterFirst, FactCurahHujan::where('tahun', 2026)->count());

        // Validasi NULL ('tidakada') dan nol valid ('tetap')
        $this->assertNull(
            FactCurahHujan::where('id_data', '9.29.0009')->where('tahun', 2026)->value('curah_hujan_mm')
        );
        $validZero = FactCurahHujan::where('id_data', '1.03.0008.001')->where('tahun', 2026)->value('curah_hujan_mm');
        $this->assertNotNull($validZero);
        $this->assertEquals(0.0, (float) $validZero);

        // Pastikan data historis 2021–2025 tidak berubah
        $this->assertSame($histBeforeCount, FactCurahHujan::whereBetween('tahun', [2021, 2025])->count());
        $this->assertEquals(
            (float) $hist2025Sample,
            (float) FactCurahHujan::where('id_data', '1.03.0008')->where('tahun', 2025)->value('curah_hujan_mm')
        );

        // Jalankan regenerasi interpolasi IDW (otomatis mendeteksi 2026)
        $interpService = app(RainfallInterpolationService::class);
        $interpResult = $interpService->generateInterpolation();
        $this->assertTrue($interpResult['success']);
        $this->assertSame(2026, $interpResult['year']);
        $this->assertSame(75, $interpResult['kalurahan_count']);
        $this->assertSame(17, $interpResult['kapanewon_count']);
        $this->assertGreaterThanOrEqual(8, $interpResult['station_count']);
        $this->assertSame(92, FactCurahHujanInterpolasi::where('tahun', 2026)->count());

        // Verifikasi endpoint /api/dashboard
        Cache::flush();
        $dashResp = $this->getJson('/api/dashboard');
        $dashResp->assertStatus(200);
        $this->assertSame('2021–2026', $dashResp->json('meta.sources.rainfall.data_period'));
        $this->assertSame('derived:idw_curah_hujan_tahunan_2026', $dashResp->json('geospatial.layers.rainfall.typeName'));
        $this->assertSame('2026', $dashResp->json('geospatial.layers.rainfall.period'));

        $annualYears = array_column($dashResp->json('analytics.annual') ?? [], 'tahun');
        $this->assertContains('2021', $annualYears);
        $this->assertContains('2025', $annualYears);
        $this->assertContains('2026', $annualYears);

        // Verifikasi endpoint /api/geospatial/layers/rainfall
        $layerResp = $this->get('/api/geospatial/layers/rainfall');
        $layerResp->assertStatus(200);
        $geo = json_decode((string) $layerResp->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('FeatureCollection', $geo['type']);
        $this->assertCount(75, $geo['features']);
        $this->assertSame(2026, (int) ($geo['features'][0]['properties']['tahun'] ?? 0));
    }
}
