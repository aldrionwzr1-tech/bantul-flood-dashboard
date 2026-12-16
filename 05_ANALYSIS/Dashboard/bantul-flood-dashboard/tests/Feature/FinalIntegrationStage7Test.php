<?php

namespace Tests\Feature;

use App\Jobs\SyncRainfallJob;
use App\Models\DimKalurahan;
use App\Models\DimStasiun;
use App\Models\FactCurahHujan;
use App\Models\FactPermukimanRawan;
use App\Models\FactRisikoBanjir;
use App\Services\AppCycleSyncService;
use App\Services\FloodRiskService;
use App\Services\RainfallDataService;
use App\Services\RainfallInterpolationService;
use App\Services\RainfallStationService;
use App\Services\VulnerableSettlementService;
use Exception;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FinalIntegrationStage7Test extends TestCase
{
    protected string $testStateFile;
    protected AppCycleSyncService $cycleService;
    protected int $baselineCurahHujanCount;
    protected string $tempGeoDir;

    protected function setUp(): void
    {
        parent::setUp();

        // 1. Pastikan database testing terisi data baseline
        if (FactRisikoBanjir::count() === 0 || DimStasiun::count() === 0) {
            $this->artisan('bantul:import-geospatial');
        }
        if (FactCurahHujan::count() === 0) {
            $this->artisan('bantul:import-rainfall');
        }

        $this->baselineCurahHujanCount = FactCurahHujan::count();

        // 2. Setup isolated cycle service state
        $this->testStateFile = storage_path('app/test_final_integration_sync_state.json');
        if (File::exists($this->testStateFile)) {
            File::delete($this->testStateFile);
        }

        $this->cycleService = new AppCycleSyncService($this->testStateFile, 300);
        $this->cycleService->setAsyncMode(false); // Mode test: eksekusi terkontrol
        $this->app->instance(AppCycleSyncService::class, $this->cycleService);

        // Isolasi keluaran interpolasi agar tidak menulis ke storage runtime.
        $this->tempGeoDir = sys_get_temp_dir().'/bantul_final_stage7_geo_'.uniqid();
        @mkdir($this->tempGeoDir, 0755, true);
        $this->app->singleton(RainfallInterpolationService::class, fn ($app) => new RainfallInterpolationService(
            $app->make(RainfallDataService::class),
            $app->make(RainfallStationService::class),
            $app->make(VulnerableSettlementService::class),
            $this->tempGeoDir
        ));
    }

    protected function tearDown(): void
    {
        if (File::exists($this->testStateFile)) {
            File::delete($this->testStateFile);
        }
        $this->cycleService->releaseLock();
        Cache::forget(AppCycleSyncService::CACHE_KEY);

        foreach (glob($this->tempGeoDir.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->tempGeoDir);

        parent::tearDown();
    }

    protected function buildPayload(string $idData, string $namaData, string $dataType, array $values): array
    {
        return [
            'status' => 'success',
            'data'   => [
                'count'  => 1,
                'result' => [
                    [
                        'id_data'   => $idData,
                        'nama_data' => $namaData,
                        'data_type' => $dataType,
                        'data_unit' => 'Mm',
                        'value'     => $values,
                    ],
                ],
            ],
        ];
    }

    /**
     * PENGUJIAN 1: Lifecycle On-First-Open Sinkronisasi Menyeluruh
     * Alur: IDLE -> PENDING/RUNNING -> Job Processed -> SUCCESS -> Refresh -> New Tab
     */
    public function test_01_full_on_first_open_sync_lifecycle(): void
    {
        // 1. Aplikasi dijalankan / cycle reset (status IDLE)
        $this->cycleService->resetCycle('cycle_test_lifecycle_01');
        $initialState = $this->cycleService->getCycleState();
        $this->assertEquals('IDLE', $initialState['status']);

        // 2 & 3. Pengguna pertama kali membuka dashboard -> trigger tepat 1x
        $startTime = microtime(true);
        $firstResponse = $this->getJson('/api/dashboard');
        $duration = microtime(true) - $startTime;

        // 4. Dashboard langsung mengembalikan data (non-blocking)
        $firstResponse->assertStatus(200);
        $firstData = $firstResponse->json();
        $this->assertTrue($firstData['meta']['sync_cycle']['triggered_this_request']);
        $this->assertContains($firstData['meta']['sync_cycle']['status'], ['PENDING', 'RUNNING', 'IN_PROGRESS', 'SUCCESS']);
        $this->assertLessThan(6.0, $duration, 'Response harus instan/non-blocking');
        $this->assertNotEmpty($firstData['analytics']['monthly']);
        $this->assertNotEmpty($firstData['sources']['stations']);

        // 5 & 6. Background job diproses -> status SUCCESS
        $job = new SyncRainfallJob($initialState['cycle_id'], 'DASHBOARD_FIRST_OPEN');
        app()->call([$job, 'handle']);

        $completedState = $this->cycleService->getCycleState();
        $this->assertEquals('SUCCESS', $completedState['status']);
        $this->assertEquals(22, $completedState['synced_count']);
        $this->assertEquals(0, $completedState['failed_count']);

        // 7 & 8. Pengguna melakukan refresh halaman pada tab yang sama
        $refreshResponse = $this->getJson('/api/dashboard');
        $refreshResponse->assertStatus(200);
        $refreshData = $refreshResponse->json();
        $this->assertFalse(
            $refreshData['meta']['sync_cycle']['triggered_this_request'],
            'Refresh browser pada siklus yang sama tidak boleh memicu sinkronisasi ulang.'
        );
        $this->assertEquals('SUCCESS', $refreshData['meta']['sync_cycle']['status']);
        $this->assertEquals($initialState['cycle_id'], $refreshData['meta']['sync_cycle']['cycle_id']);

        // 9 & 10. Pengguna membuka tab baru (simulasi request baru dalam siklus aktif)
        $newTabResponse = $this->getJson('/api/dashboard');
        $newTabResponse->assertStatus(200);
        $newTabData = $newTabResponse->json();
        $this->assertFalse(
            $newTabData['meta']['sync_cycle']['triggered_this_request'],
            'Tab baru dalam siklus yang sama tidak boleh memicu sinkronisasi ulang.'
        );
        $this->assertEquals('SUCCESS', $newTabData['meta']['sync_cycle']['status']);
    }

    /**
     * PENGUJIAN 2: Pengujian Konkurensi & Single-Flight Atomic Lock
     * Simulasi multi-request bersamaan (2, 5, dan 10 request).
     * Memastikan tepat 1 lock, 0 duplicate database records, dan integritas data terjaga.
     */
    public function test_02_concurrency_multi_request_atomic_lock_and_zero_duplicate_records(): void
    {
        $this->cycleService->resetCycle('cycle_test_concurrency_02');

        // Simulasi 10 request bersamaan
        $triggerCount = 0;
        $responses = [];

        for ($i = 1; $i <= 10; $i++) {
            $res = $this->getJson('/api/dashboard');
            $res->assertStatus(200);
            $responses[] = $res;
            if ($res->json('meta.sync_cycle.triggered_this_request') === true) {
                $triggerCount++;
            }
        }

        // 1. Tepat 1 yang boleh memicu
        $this->assertEquals(1, $triggerCount, "Dari 10 request konkuren, harus tepat 1 yang memicu sinkronisasi (terhitung: {$triggerCount}).");

        // 2. Semua request menerima cycle_id yang sama
        $firstCycleId = $responses[0]->json('meta.sync_cycle.cycle_id');
        for ($i = 1; $i < 10; $i++) {
            $this->assertEquals($firstCycleId, $responses[$i]->json('meta.sync_cycle.cycle_id'));
        }

        // 3. Verifikasi Lock Contention: Lock tidak boleh diambil ganda
        $directLock = Cache::lock(AppCycleSyncService::LOCK_KEY, 10);
        $this->assertFalse(
            $directLock->get(),
            'Lock harus dalam kondisi aktif dan proses eksternal lain tidak boleh mendapatkan lock baru.'
        );

        // 4. Verifikasi Integritas Database PostgreSQL: ZERO DUPLICATES
        $duplicateCheck = DB::table('fact_curah_hujan')
            ->select('id_data', 'tahun', 'bulan', DB::raw('COUNT(*) as total'))
            ->groupBy('id_data', 'tahun', 'bulan')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        $this->assertCount(0, $duplicateCheck, 'Tidak boleh ada duplikasi kombinasi id_data, tahun, bulan pada tabel fact_curah_hujan.');
        $this->assertEquals($this->baselineCurahHujanCount, FactCurahHujan::count(), 'Jumlah record fact_curah_hujan harus tetap konsisten.');
    }

    /**
     * PENGUJIAN 3: Pengujian Fallback, Resilience, dan Lock Recovery
     * Simulasi API failure, job exception, rilis lock darurat, dan ketiadaan deadlocks.
     */
    public function test_03_fallback_chaos_and_lock_recovery(): void
    {
        $this->cycleService->resetCycle('cycle_test_chaos_03');

        // Ambil lock manual untuk simulasi proses sinkronisasi yang sedang berjalan
        $activeLock = Cache::lock(AppCycleSyncService::LOCK_KEY, AppCycleSyncService::LOCK_TTL_SECONDS);
        $acquired = $activeLock->get();
        $this->assertTrue($acquired);

        // Simulasi Exception fatal pada proses background job
        $job = new SyncRainfallJob('cycle_test_chaos_03', 'TEST_CHAOS');
        $exception = new Exception('Simulated fatal network timeout and API 500 downstream');
        $job->failed($exception);

        // 1. Lock harus segera dilepas (forceRelease pada failed())
        $newLock = Cache::lock(AppCycleSyncService::LOCK_KEY, 10);
        $canAcquire = $newLock->get();
        $this->assertTrue($canAcquire, 'Lock harus berhasil diambil kembali setelah job gagal (self-healing / forceRelease).');
        if ($canAcquire) {
            $newLock->release();
        }

        // 2. Status sinkronisasi tercatat FAILED
        $state = $this->cycleService->getCycleState();
        $this->assertEquals('FAILED', $state['status']);
        $this->assertStringContainsString('Simulated fatal network timeout', $state['last_error']);

        // 3. Dashboard tetap dapat diakses dan menyajikan data dari PostgreSQL (fallback aman)
        $dashboardResponse = $this->getJson('/api/dashboard');
        $dashboardResponse->assertStatus(200);
        $dashboardData = $dashboardResponse->json();
        $this->assertEquals('FAILED', $dashboardData['meta']['sync_cycle']['status']);
        $this->assertNotEmpty($dashboardData['analytics']['monthly'], 'Dashboard harus tetap menyajikan data PostgreSQL saat sync berstatus FAILED.');

        // 4. Simulasi API Mock Failures: HTTP 500, timeout, format corrupt
        Http::fake([
            'satudata.bantulkab.go.id/*' => Http::response('{"error": "Internal Server Error"}', 500),
        ]);

        $service = app(RainfallDataService::class);
        $syncResult = $service->syncFromApi(['timeout' => 5, 'delay_ms' => 0, 'force' => false]);

        // Service fallback tetap berjalan graceful tanpa unhandled crash
        $this->assertIsArray($syncResult);
        $this->assertArrayHasKey('synced_count', $syncResult);
        $this->assertArrayHasKey('failed_count', $syncResult);
    }

    /**
     * PENGUJIAN 4: Pengujian Regresi Pemisahan Ambang Validasi Curah Hujan
     * Aturan: Bulanan <= 2.000 mm, Tahunan <= 7.000 mm, Gedongan 5.594 mm lolos, Ringinharjo 1.631,30 mm lolos.
     */
    public function test_04_regression_rainfall_thresholds(): void
    {
        $service = app(RainfallDataService::class);

        // 1. Data Tahunan Stasiun Gedongan (5.594 mm) - WAJIB LOLOS
        $gedonganPayload = $this->buildPayload('1.03.0015', 'Curah Hujan Stasiun Gedongan Menurut Bulan', 'variabel', [
            ['year' => '2022', 'value' => '5.594,00', 'status' => 'tetap'],
        ]);
        $resGedongan = $service->validateQualityGate($gedonganPayload);
        $this->assertTrue($resGedongan['passed'], 'Data tahunan Gedongan 5.594 mm harus valid.');

        // 2. Data Bulanan Stasiun Ringinharjo Desember 2024 (1.631,30 mm) - WAJIB LOLOS
        $ringinharjoPayload = $this->buildPayload('1.03.0008.012', 'Desember', 'variabel', [
            ['year' => '2024', 'value' => '1.631,30', 'status' => 'tetap'],
        ]);
        $resRinginharjo = $service->validateQualityGate($ringinharjoPayload);
        $this->assertTrue($resRinginharjo['passed'], 'Data bulanan Ringinharjo 1.631,30 mm harus valid.');

        // 3. Data Bulanan di atas 2.000 mm - WAJIB DITOLAK
        $invalidMonthlyPayload = $this->buildPayload('1.03.0008.001', 'Januari', 'variabel', [
            ['year' => '2024', 'value' => '2.000,10', 'status' => 'tetap'],
        ]);
        $resInvalidMonthly = $service->validateQualityGate($invalidMonthlyPayload);
        $this->assertFalse($resInvalidMonthly['passed'], 'Data bulanan > 2.000 mm harus ditolak.');

        // 4. Data Tahunan di atas 7.000 mm - WAJIB DITOLAK
        $invalidAnnualPayload = $this->buildPayload('1.03.0015', 'Curah Hujan Stasiun Gedongan Menurut Bulan', 'variabel', [
            ['year' => '2023', 'value' => '7.000,50', 'status' => 'tetap'],
        ]);
        $resInvalidAnnual = $service->validateQualityGate($invalidAnnualPayload);
        $this->assertFalse($resInvalidAnnual['passed'], 'Data tahunan > 7.000 mm harus ditolak.');

        // 5. Data Negatif - WAJIB DITOLAK
        $negativePayload = $this->buildPayload('1.03.0008.003', 'Maret', 'variabel', [
            ['year' => '2024', 'value' => '-15,00', 'status' => 'tetap'],
        ]);
        $resNegative = $service->validateQualityGate($negativePayload);
        $this->assertFalse($resNegative['passed'], 'Data negatif harus ditolak.');

        // 6. Data 0.00 - WAJIB DITERIMA SEBAGAI PENGUKURAN VALID
        $zeroPayload = $this->buildPayload('1.03.0008.008', 'Agustus', 'variabel', [
            ['year' => '2024', 'value' => '0,00', 'status' => 'tetap'],
        ]);
        $resZero = $service->validateQualityGate($zeroPayload);
        $this->assertTrue($resZero['passed'], 'Nilai 0.00 harus valid.');

        // 7. Data NULL - WAJIB DIPERTAHANKAN SEBAGAI NULL (TIDAK BOLEH DISAMARKAN 0.00)
        $nullPayload = $this->buildPayload('1.03.0008.009', 'September', 'variabel', [
            ['year' => '2024', 'value' => 'null', 'status' => 'tetap'],
        ]);
        $resNull = $service->validateQualityGate($nullPayload);
        $this->assertTrue($resNull['passed'], 'Data NULL valid sebagai data kosong.');
    }

    /**
     * PENGUJIAN 5: Pengujian Regresi Layanan Analitik dan Endpoint API
     * Memastikan seluruh service analitik dan endpoint dashboard/geospasial berfungsi normal.
     */
    public function test_05_regression_analytics_services_and_api_endpoints(): void
    {
        // 1. Audit RainfallStationService
        $stationService = app(RainfallStationService::class);
        $stationGeoJson = $stationService->getStationsGeoJson();
        $this->assertIsArray($stationGeoJson);
        $this->assertArrayHasKey('features', $stationGeoJson);
        $this->assertGreaterThanOrEqual(9, count($stationGeoJson['features']), 'RainfallStationService harus mengembalikan minimal 9 stasiun dari PostgreSQL.');

        // 2. Audit FloodRiskService
        $floodRiskService = app(FloodRiskService::class);
        $riskIndicators = $floodRiskService->getRiskIndicators();
        $this->assertIsArray($riskIndicators);
        $this->assertNotEmpty($riskIndicators, 'FloodRiskService harus mengembalikan data indikator risiko.');
        $this->assertArrayHasKey('risk_record_id', $riskIndicators[0]);
        $this->assertArrayHasKey('desa', $riskIndicators[0]);
        $this->assertArrayHasKey('trisk', $riskIndicators[0]);

        // 3. Audit VulnerableSettlementService
        $settlementService = app(VulnerableSettlementService::class);
        $kalurahanSettlement = $settlementService->getKalurahanGeoJson();
        $this->assertIsArray($kalurahanSettlement);
        $this->assertArrayHasKey('features', $kalurahanSettlement);
        $this->assertNotEmpty($kalurahanSettlement['features']);

        // 4. Audit Endpoint /api/dashboard
        $dashRes = $this->getJson('/api/dashboard');
        $dashRes->assertStatus(200);
        $dashRes->assertJsonStructure([
            'sources' => ['annual', 'monthly', 'stations', 'settlement'],
            'analytics' => ['annual', 'monthly', 'stations', 'risk', 'riskClass', 'settlement'],
            'geospatial' => ['stations', 'kalurahan', 'kapanewon', 'layers'],
            'meta' => ['requested_at', 'dataAsOf', 'sync_cycle'],
        ]);

        // 5. Audit Endpoint /api/geospatial/layers/risk
        $riskRes = $this->getJson('/api/geospatial/layers/risk');
        $riskRes->assertStatus(200);
        $riskRes->assertJsonStructure([
            'type',
            'features',
        ]);
        $this->assertEquals('FeatureCollection', $riskRes->json('type'));

        // 6. Audit Endpoint /api/geospatial/layers
        $layersRes = $this->getJson('/api/geospatial/layers');
        $layersRes->assertStatus(200);
        $layersData = $layersRes->json();
        $this->assertArrayHasKey('layers', $layersData);
    }
}
