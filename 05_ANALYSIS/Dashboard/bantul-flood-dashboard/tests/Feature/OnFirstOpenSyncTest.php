<?php

namespace Tests\Feature;

use App\Models\FactCurahHujan;
use App\Models\FactRisikoBanjir;
use App\Models\DimStasiun;
use App\Services\AppCycleSyncService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class OnFirstOpenSyncTest extends TestCase
{
    protected string $testStateFile;
    protected AppCycleSyncService $cycleService;

    protected function setUp(): void
    {
        parent::setUp();

        // Pastikan database testing memiliki data
        if (FactRisikoBanjir::count() === 0 || DimStasiun::count() === 0) {
            $this->artisan('bantul:import-geospatial');
        }
        if (FactCurahHujan::count() === 0) {
            $this->artisan('bantul:import-rainfall');
        }

        $this->testStateFile = storage_path('app/test_sync_cycle_state.json');
        if (File::exists($this->testStateFile)) {
            File::delete($this->testStateFile);
        }

        $this->cycleService = new AppCycleSyncService($this->testStateFile, 300);
        $this->cycleService->setAsyncMode(false); // Mode test: tidak spawn external detached process
        $this->app->instance(AppCycleSyncService::class, $this->cycleService);
    }

    protected function tearDown(): void
    {
        if (File::exists($this->testStateFile)) {
            File::delete($this->testStateFile);
        }
        Cache::forget(AppCycleSyncService::LOCK_KEY);
        Cache::forget(AppCycleSyncService::CACHE_KEY);

        parent::tearDown();
    }

    /**
     * Pengujian 1 & 2: Pengguna pertama kali membuka dashboard, menerima data PostgreSQL tanpa menunggu.
     */
    public function test_first_open_triggers_sync_and_returns_data_immediately(): void
    {
        $this->cycleService->resetCycle('cycle_test_first_open');

        $startTime = microtime(true);
        $response = $this->getJson('/api/dashboard');
        $duration = microtime(true) - $startTime;

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'sources' => ['annual', 'monthly', 'stations', 'settlement'],
            'analytics',
            'geospatial',
            'meta' => [
                'sync_cycle' => [
                    'cycle_id',
                    'status',
                    'triggered_this_request',
                ],
            ],
        ]);

        $data = $response->json();
        $this->assertTrue($data['meta']['sync_cycle']['triggered_this_request']);
        $this->assertContains($data['meta']['sync_cycle']['status'], ['PENDING', 'RUNNING', 'IN_PROGRESS', 'SUCCESS', 'COMPLETED']);
        $this->assertLessThan(6.0, $duration, 'Waktu respon dashboard harus non-blocking (jauh di bawah durasi sinkronisasi 22 API eksternal yang memakan waktu > 10 detik).');
    }

    /**
     * Pengujian 3: Refresh browser (panggilan kedua) tidak memicu sinkronisasi berulang.
     */
    public function test_browser_refresh_does_not_retrigger_sync(): void
    {
        $this->cycleService->resetCycle('cycle_test_refresh');

        // Panggilan pertama
        $firstResponse = $this->getJson('/api/dashboard');
        $firstResponse->assertStatus(200);
        $this->assertTrue($firstResponse->json('meta.sync_cycle.triggered_this_request'));

        // Panggilan kedua (simulasi refresh halaman)
        $refreshResponse = $this->getJson('/api/dashboard');
        $refreshResponse->assertStatus(200);
        $this->assertFalse(
            $refreshResponse->json('meta.sync_cycle.triggered_this_request'),
            'Refresh browser tidak boleh memicu sinkronisasi ulang.'
        );
    }

    /**
     * Pengujian 4: Membuka dashboard dari tab kedua tidak memicu sinkronisasi ganda.
     */
    public function test_second_tab_does_not_trigger_sync_when_sync_in_progress_or_completed(): void
    {
        $this->cycleService->resetCycle('cycle_test_tab');

        // Tab 1 memicu sinkronisasi
        $tab1Response = $this->getJson('/api/dashboard');
        $tab1Response->assertStatus(200);
        $this->assertTrue($tab1Response->json('meta.sync_cycle.triggered_this_request'));

        // Tab 2 dibuka beberapa saat kemudian
        $tab2Response = $this->getJson('/api/dashboard');
        $tab2Response->assertStatus(200);
        $this->assertFalse($tab2Response->json('meta.sync_cycle.triggered_this_request'));
        $this->assertEquals(
            $tab1Response->json('meta.sync_cycle.cycle_id'),
            $tab2Response->json('meta.sync_cycle.cycle_id')
        );
    }

    /**
     * Pengujian 5: Membuka dashboard menggunakan dua sesi pengguna konkuren (Simulasi Atomic Lock).
     */
    public function test_concurrent_requests_handled_by_atomic_lock(): void
    {
        $this->cycleService->resetCycle('cycle_test_concurrency');

        // Kunci atomic lock secara manual seolah-olah sesi A sedang menjalankan proses pemicuan
        $lock = Cache::lock(AppCycleSyncService::LOCK_KEY, 60);
        $this->assertTrue($lock->get());

        try {
            // Sesi B masuk saat lock aktif
            $responseSessionB = $this->getJson('/api/dashboard');
            $responseSessionB->assertStatus(200);
            $this->assertFalse(
                $responseSessionB->json('meta.sync_cycle.triggered_this_request'),
                'Sesi B tidak boleh memicu proses kedua saat lock aktif.'
            );
        } finally {
            $lock->release();
        }
    }

    /**
     * Pengujian 6: Memastikan trigger tidak berjalan berulang saat status COMPLETED.
     */
    public function test_trigger_does_not_run_when_cycle_completed(): void
    {
        $this->cycleService->resetCycle('cycle_test_completed');
        $this->cycleService->markSyncCompleted([
            'status'           => 'SUCCESS',
            'synced_count'     => 22,
            'failed_count'     => 0,
            'total_indicators' => 22,
            'duration_sec'     => 1.5,
        ]);

        $this->assertFalse($this->cycleService->shouldTriggerSync());

        $response = $this->getJson('/api/dashboard');
        $response->assertStatus(200);
        $this->assertFalse($response->json('meta.sync_cycle.triggered_this_request'));
        $this->assertContains($response->json('meta.sync_cycle.status'), ['SUCCESS', 'COMPLETED']);
    }

    /**
     * Pengujian 7: Memastikan status siklus sinkronisasi dapat dibaca secara lengkap dan persisten.
     */
    public function test_sync_status_is_readable_and_persistent(): void
    {
        $this->cycleService->resetCycle('cycle_test_persistence');
        $state = $this->cycleService->getCycleState();

        $this->assertEquals('cycle_test_persistence', $state['cycle_id']);
        $this->assertEquals('IDLE', $state['status']);

        $this->cycleService->markSyncCompleted([
            'status'           => 'SUCCESS',
            'synced_count'     => 22,
            'failed_count'     => 0,
            'total_indicators' => 22,
            'duration_sec'     => 2.3,
        ]);

        $updatedState = $this->cycleService->getCycleState();
        $this->assertContains($updatedState['status'], ['SUCCESS', 'COMPLETED']);
        $this->assertEquals(22, $updatedState['synced_count']);
        $this->assertNotNull($updatedState['completed_at']);
        $this->assertFileExists($this->testStateFile);
    }

    /**
     * Pengujian 8: Memastikan data lama PostgreSQL tetap tersedia selama sinkronisasi berjalan.
     */
    public function test_existing_data_remains_available_during_sync(): void
    {
        $this->cycleService->resetCycle('cycle_test_data_available');

        // Set status IN_PROGRESS secara artifisial
        $state = $this->cycleService->getCycleState();
        $state['status'] = 'IN_PROGRESS';
        $state['triggered_at'] = now()->toIso8601String();
        $this->cycleService->saveCycleState($state);

        $response = $this->getJson('/api/dashboard');
        $response->assertStatus(200);

        // Pastikan dataset dan layer tetap berisi data PostgreSQL
        $sources = $response->json('sources');
        $this->assertNotEmpty($sources['annual'], 'Data tahunan tetap harus ada.');
        $this->assertNotEmpty($sources['monthly'], 'Data bulanan tetap harus ada.');
        $this->assertNotEmpty($sources['stations'], 'Data stasiun tetap harus ada.');
        $this->assertNotEmpty($sources['settlement'], 'Data permukiman rawan tetap harus ada.');
    }
}
