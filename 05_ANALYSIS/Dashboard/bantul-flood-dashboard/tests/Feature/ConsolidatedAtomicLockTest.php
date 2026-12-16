<?php

namespace Tests\Feature;

use App\Jobs\SyncRainfallJob;
use App\Services\AppCycleSyncService;
use App\Services\RainfallDataService;
use App\Services\SyncAlertService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class ConsolidatedAtomicLockTest extends TestCase
{
    protected string $testStateFile;
    protected AppCycleSyncService $cycleService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->testStateFile = storage_path('app/test_consolidated_lock_state.json');
        @unlink($this->testStateFile);
        Cache::forget(AppCycleSyncService::CACHE_KEY);
        Cache::lock(AppCycleSyncService::LOCK_KEY, AppCycleSyncService::LOCK_TTL_SECONDS)->forceRelease();

        $this->cycleService = new AppCycleSyncService($this->testStateFile, 300);
        $this->cycleService->setAsyncMode(false);
        $this->app->instance(AppCycleSyncService::class, $this->cycleService);
    }

    protected function tearDown(): void
    {
        @unlink($this->testStateFile);
        Cache::forget(AppCycleSyncService::CACHE_KEY);
        Cache::lock(AppCycleSyncService::LOCK_KEY, AppCycleSyncService::LOCK_TTL_SECONDS)->forceRelease();
        Mockery::close();
        parent::tearDown();
    }

    public function test_cli_skips_sync_when_shared_lock_is_active(): void
    {
        $lock = Cache::lock(AppCycleSyncService::LOCK_KEY, AppCycleSyncService::LOCK_TTL_SECONDS);
        $this->assertTrue($lock->get());

        $mockRainfall = Mockery::mock(RainfallDataService::class);
        $mockRainfall->shouldReceive('syncFromApi')->never();
        $this->app->instance(RainfallDataService::class, $mockRainfall);

        try {
            $exitCode = Artisan::call('bantul:sync-rainfall', ['--no-alert' => true, '--no-interpolate' => true]);
            $this->assertSame(0, $exitCode);
            $this->assertStringContainsString('atomic lock', Artisan::output());
        } finally {
            $lock->release();
        }
    }

    public function test_on_first_open_skips_sync_when_shared_lock_is_held_by_cli(): void
    {
        $lock = $this->cycleService->acquireLock();
        $this->assertNotNull($lock);

        try {
            $res = $this->cycleService->checkAndTriggerOnFirstOpen();
            $this->assertFalse($res['triggered']);
            $this->assertSame('RUNNING', $res['status']);
        } finally {
            $this->cycleService->releaseLock($lock);
        }
    }

    public function test_concurrent_cli_and_on_first_open_execute_only_once(): void
    {
        $syncCallCount = 0;
        $mockRainfall = Mockery::mock(RainfallDataService::class);
        $mockRainfall->shouldReceive('syncFromApi')
            ->once()
            ->andReturnUsing(function () use (&$syncCallCount) {
                $syncCallCount++;

                // Saat CLI sedang memegang lock, On-First-Open tidak boleh ikut memicu sync
                $onOpenRes = $this->cycleService->checkAndTriggerOnFirstOpen();
                $this->assertFalse($onOpenRes['triggered']);

                return [
                    'status'              => 'SUCCESS',
                    'total_indicators'    => 22,
                    'synced_count'        => 22,
                    'failed_count'        => 0,
                    'duration_sec'        => 0.1,
                    'timestamp'           => now()->toIso8601String(),
                    'is_recovery_success' => false,
                    'details'             => [],
                ];
            });
        $this->app->instance(RainfallDataService::class, $mockRainfall);

        $exitCode = Artisan::call('bantul:sync-rainfall', ['--no-alert' => true, '--no-interpolate' => true]);
        $this->assertSame(0, $exitCode);
        $this->assertSame(1, $syncCallCount);
        $this->assertSame('SUCCESS', $this->cycleService->getCycleState()['status']);

        // Lock harus sudah dilepas setelah selesai
        $reacquire = Cache::lock(AppCycleSyncService::LOCK_KEY, 10);
        $this->assertTrue($reacquire->get());
        $reacquire->release();
    }

    public function test_lock_and_state_are_safely_cleaned_up_on_cli_exception(): void
    {
        $mockRainfall = Mockery::mock(RainfallDataService::class);
        $mockRainfall->shouldReceive('syncFromApi')
            ->once()
            ->andThrow(new RuntimeException('Simulated CLI sync crash'));
        $this->app->instance(RainfallDataService::class, $mockRainfall);

        $threw = false;
        try {
            Artisan::call('bantul:sync-rainfall', ['--no-alert' => true, '--no-interpolate' => true]);
        } catch (RuntimeException $e) {
            $threw = true;
            $this->assertSame('Simulated CLI sync crash', $e->getMessage());
        }

        $this->assertTrue($threw);
        $this->assertSame('FAILED', $this->cycleService->getCycleState()['status']);

        // Lock wajib sudah dilepas meskipun exception terjadi
        $reacquire = Cache::lock(AppCycleSyncService::LOCK_KEY, 10);
        $this->assertTrue($reacquire->get());
        $reacquire->release();
    }

    public function test_lock_and_state_are_safely_cleaned_up_on_job_exception(): void
    {
        $this->cycleService->resetCycle('cycle_job_err');

        $lock = $this->cycleService->acquireLock();
        $this->assertNotNull($lock);

        $mockRainfall = Mockery::mock(RainfallDataService::class);
        $mockRainfall->shouldReceive('syncFromApi')
            ->once()
            ->andThrow(new RuntimeException('Simulated Job sync crash'));

        $job = new SyncRainfallJob('cycle_job_err', 'DASHBOARD_FIRST_OPEN');
        $threw = false;
        try {
            $job->handle($mockRainfall, $this->cycleService, app(SyncAlertService::class));
        } catch (RuntimeException $e) {
            $threw = true;
            $this->assertSame('Simulated Job sync crash', $e->getMessage());
        }

        $this->assertTrue($threw);
        $this->assertSame('FAILED', $this->cycleService->getCycleState()['status']);

        // Lock wajib sudah dilepas di finally
        $reacquire = Cache::lock(AppCycleSyncService::LOCK_KEY, 10);
        $this->assertTrue($reacquire->get());
        $reacquire->release();
    }
}
