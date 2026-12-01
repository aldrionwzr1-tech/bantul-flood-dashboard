<?php

namespace Tests\Feature;

use App\Jobs\SyncRainfallJob;
use App\Models\DimStasiun;
use App\Models\FactCurahHujan;
use App\Models\FactRisikoBanjir;
use App\Services\AppCycleSyncService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;
use Throwable;

class ConcurrencyAndAtomicLockTest extends TestCase
{
    protected string $testStateFile;
    protected AppCycleSyncService $cycleService;

    protected function setUp(): void
    {
        parent::setUp();

        // Pastikan tabel database pengujian terisi
        if (FactRisikoBanjir::count() === 0 || DimStasiun::count() === 0) {
            $this->artisan('bantul:import-geospatial');
        }
        if (FactCurahHujan::count() === 0) {
            $this->artisan('bantul:import-rainfall');
        }

        $this->testStateFile = storage_path('app/test_concurrency_sync_state.json');
        if (File::exists($this->testStateFile)) {
            File::delete($this->testStateFile);
        }

        $this->cycleService = new AppCycleSyncService($this->testStateFile, 300);
        $this->cycleService->setAsyncMode(false); // Mode test: tidak memicu detached OS process
        $this->app->instance(AppCycleSyncService::class, $this->cycleService);
    }

    protected function tearDown(): void
    {
        if (File::exists($this->testStateFile)) {
            File::delete($this->testStateFile);
        }
        $this->cycleService->releaseLock();
        Cache::forget(AppCycleSyncService::CACHE_KEY);

        parent::tearDown();
    }

    /**
     * Skenario 1: Dua request dashboard secara bersamaan.
     */
    public function test_two_concurrent_requests_trigger_only_once(): void
    {
        $this->cycleService->resetCycle('cycle_test_two_concurrent');

        // Request 1 memicu sinkronisasi
        $res1 = $this->getJson('/api/dashboard');
        $res1->assertStatus(200);
        $this->assertTrue($res1->json('meta.sync_cycle.triggered_this_request'));

        // Request 2 datang seketika saat siklus sudah aktif
        $res2 = $this->getJson('/api/dashboard');
        $res2->assertStatus(200);
        $this->assertFalse(
            $res2->json('meta.sync_cycle.triggered_this_request'),
            'Request kedua tidak boleh memicu proses sinkronisasi kedua.'
        );
        $this->assertEquals($res1->json('meta.sync_cycle.cycle_id'), $res2->json('meta.sync_cycle.cycle_id'));
    }

    /**
     * Skenario 2: Lima request dashboard secara bersamaan (Simulasi Beban Multi-Pengguna).
     */
    public function test_five_concurrent_requests_trigger_exactly_once(): void
    {
        $this->cycleService->resetCycle('cycle_test_five_concurrent');

        $triggerCount = 0;
        $responses = [];

        // Simulasi 5 request beruntun/bersamaan
        for ($i = 1; $i <= 5; $i++) {
            $res = $this->getJson('/api/dashboard');
            $res->assertStatus(200);
            $responses[] = $res;
            if ($res->json('meta.sync_cycle.triggered_this_request') === true) {
                $triggerCount++;
            }
        }

        $this->assertEquals(
            1,
            $triggerCount,
            "Dari 5 request bersamaan, tepat 1 request yang boleh memicu (ditemukan: {$triggerCount})."
        );

        // Pastikan seluruh request menerima dataset valid tanpa error
        foreach ($responses as $idx => $r) {
            $this->assertNotEmpty($r->json('sources.annual'), "Request #{$idx} harus memiliki data annual.");
        }
    }

    /**
     * Skenario 3: Dua tab browser membuka dashboard bersamaan dengan simulasi atomic lock aktif.
     */
    public function test_two_browser_tabs_share_same_cycle_and_prevent_double_execution(): void
    {
        $this->cycleService->resetCycle('cycle_test_browser_tabs');

        // Tab 1 memperoleh atomic lock
        $lock = Cache::lock(AppCycleSyncService::LOCK_KEY, 180);
        $this->assertTrue($lock->get());

        try {
            // Tab 2 memanggil dashboard saat lock dipegang oleh Tab 1
            $resTab2 = $this->getJson('/api/dashboard');
            $resTab2->assertStatus(200);
            $this->assertFalse($resTab2->json('meta.sync_cycle.triggered_this_request'));
            $this->assertStringContainsString('Permintaan bersamaan terdeteksi', $resTab2->json('meta.sync_cycle.trigger_reason'));
        } finally {
            $lock->release();
        }
    }

    /**
     * Skenario 4: Job sedang berjalan (RUNNING) lalu request baru datang.
     */
    public function test_new_request_does_not_trigger_when_job_is_running(): void
    {
        $this->cycleService->resetCycle('cycle_test_running');
        $this->cycleService->updateJobStatus('RUNNING', [
            'started_at' => now()->toIso8601String(),
        ]);

        $this->assertFalse($this->cycleService->shouldTriggerSync());

        $res = $this->getJson('/api/dashboard');
        $res->assertStatus(200);
        $this->assertFalse($res->json('meta.sync_cycle.triggered_this_request'));
        $this->assertEquals('RUNNING', $res->json('meta.sync_cycle.status'));
    }

    /**
     * Skenario 5: Job mengalami exception & pelepasan lock terverifikasi.
     */
    public function test_job_exception_is_handled_and_lock_released(): void
    {
        $this->cycleService->resetCycle('cycle_test_exception');

        // Simulasikan perolehan lock sebelum eksekusi job
        $lock = Cache::lock(AppCycleSyncService::LOCK_KEY, 180);
        $this->assertTrue($lock->get());

        $job = new SyncRainfallJob('cycle_test_exception', 'TEST_RUN');
        $exception = new \RuntimeException('Simulasi kegagalan koneksi API Satu Data.');

        // Eksekusi method failed()
        $job->failed($exception);

        $state = $this->cycleService->getCycleState();
        $this->assertEquals('FAILED', $state['status']);
        $this->assertStringContainsString('Simulasi kegagalan', $state['last_error']);

        // Verifikasi bahwa atomic lock telah dilepaskan dan tidak terjadi deadlock
        $testLock = Cache::lock(AppCycleSyncService::LOCK_KEY, 10);
        $this->assertTrue($testLock->get(), 'Lock harus dapat diambil kembali setelah job gagal (tidak deadlock).');
        $testLock->release();
    }

    /**
     * Skenario 6: Lock kedaluwarsa & Self-Healing Stale Lock Recovery.
     */
    public function test_stale_lock_is_detected_and_recovered(): void
    {
        $this->cycleService->resetCycle('cycle_test_stale_lock');

        // Simulasikan status RUNNING yang tertinggal sejak 4 menit lalu (> 180s TTL)
        $state = $this->cycleService->getCycleState();
        $state['status'] = 'RUNNING';
        $state['triggered_at'] = now()->subMinutes(4)->toIso8601String();
        $this->cycleService->saveCycleState($state);

        // Pastikan tidak ada lock fisik yang dipegang
        $this->cycleService->releaseLock();

        // shouldTriggerSync harus mendeteksi stale lock dan self-heal menjadi FAILED lalu izinkan retry
        $canTrigger = $this->cycleService->shouldTriggerSync();
        $this->assertTrue($canTrigger, 'Sistem harus mengizinkan self-healing pemulihan ketika lock telah kedaluwarsa.');

        $recoveredState = $this->cycleService->getCycleState();
        $this->assertEquals('FAILED', $recoveredState['status']);
        $this->assertStringContainsString('stale lock recovered', $recoveredState['last_error']);
    }

    /**
     * Skenario 7: Sinkronisasi selesai dengan sukses (SUCCESS) dan lock dilepaskan.
     */
    public function test_sync_completes_successfully_and_subsequent_calls_do_not_retrigger(): void
    {
        $this->cycleService->resetCycle('cycle_test_success');

        $this->cycleService->markSyncCompleted([
            'status'           => 'SUCCESS',
            'synced_count'     => 22,
            'failed_count'     => 0,
            'total_indicators' => 22,
            'duration_sec'     => 12.5,
        ]);

        $state = $this->cycleService->getCycleState();
        $this->assertEquals('SUCCESS', $state['status']);
        $this->assertEquals(22, $state['synced_count']);

        $res = $this->getJson('/api/dashboard');
        $res->assertStatus(200);
        $this->assertFalse($res->json('meta.sync_cycle.triggered_this_request'));
        $this->assertEquals('SUCCESS', $res->json('meta.sync_cycle.status'));
    }

    /**
     * Skenario 8: Sinkronisasi gagal dan mekanisme pemulihan (cooldown) dijalankan.
     */
    public function test_sync_failure_cooldown_and_recovery_policy(): void
    {
        $this->cycleService->resetCycle('cycle_test_failure_policy');

        // Tandai gagal dengan cooldown 300 detik
        $this->cycleService->markSyncFailed('Koneksi timeout ke gateway Satu Data.');

        $state = $this->cycleService->getCycleState();
        $this->assertEquals('FAILED', $state['status']);
        $this->assertNotNull($state['retry_after']);

        // Dalam periode cooldown: tidak boleh memicu ulang
        $this->assertFalse(
            $this->cycleService->shouldTriggerSync(),
            'Selama window cooldown aktif, tidak boleh memicu ulang sinkronisasi.'
        );

        // Simulasikan waktu cooldown telah berlalu (6 menit kemudian)
        $state['retry_after'] = now()->subMinute()->toIso8601String();
        $this->cycleService->saveCycleState($state);

        // Setelah cooldown habis: pemicuan diizinkan kembali
        $this->assertTrue(
            $this->cycleService->shouldTriggerSync(),
            'Setelah cooldown berlalu, pemulihan (retry) harus diizinkan.'
        );
    }
}
