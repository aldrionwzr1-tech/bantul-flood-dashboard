<?php

namespace Tests\Feature;

use App\Jobs\SyncRainfallJob;
use App\Services\AppCycleSyncService;
use App\Services\RainfallDataService;
use App\Services\RainfallInterpolationService;
use App\Services\SyncAlertService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class QueueReliabilityTest extends TestCase
{
    private string $tempStateFile;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempStateFile = sys_get_temp_dir().'/bantul_queue_reliability_'.uniqid().'.json';
        @unlink($this->tempStateFile);

        Cache::lock(AppCycleSyncService::LOCK_KEY, AppCycleSyncService::LOCK_TTL_SECONDS)->forceRelease();

        if (! Schema::hasTable('jobs')) {
            Schema::create('jobs', function (Blueprint $table) {
                $table->id();
                $table->string('queue')->index();
                $table->longText('payload');
                $table->unsignedTinyInteger('attempts');
                $table->unsignedInteger('reserved_at')->nullable();
                $table->unsignedInteger('available_at');
                $table->unsignedInteger('created_at');
            });
        }
        DB::table('jobs')->delete();
    }

    protected function tearDown(): void
    {
        @unlink($this->tempStateFile);
        Cache::lock(AppCycleSyncService::LOCK_KEY, AppCycleSyncService::LOCK_TTL_SECONDS)->forceRelease();

        try {
            Mockery::close();
        } finally {
            // Pastikan rollback transaksi RefreshDatabase selalu dijalankan
            // meskipun Mockery melaporkan ekspektasi yang tidak terpenuhi.
            parent::tearDown();
        }
    }

    public function test_database_retry_after_exceeds_sync_job_timeout(): void
    {
        $job = new SyncRainfallJob('cycle_cfg_check');
        $retryAfter = (int) config('queue.connections.database.retry_after');

        $this->assertGreaterThan($job->timeout, $retryAfter);
        $this->assertSame(240, $retryAfter);
        $this->assertSame(180, $job->timeout);
    }

    public function test_stale_cycle_job_is_skipped_without_releasing_active_lock_or_mutating_state(): void
    {
        $cycleService = new AppCycleSyncService($this->tempStateFile, 300, 604800);
        $cycleService->resetCycle('cycle_active_new', 'TEST_SETUP');
        $cycleService->updateJobStatus('RUNNING', ['started_at' => now()->toIso8601String()]);

        $activeLock = $cycleService->acquireLock();
        $this->assertNotNull($activeLock);

        $rainfallMock = Mockery::mock(RainfallDataService::class);
        $rainfallMock->shouldNotReceive('syncFromApi');

        $staleJob = new SyncRainfallJob('cycle_old_stale', 'DASHBOARD_FIRST_OPEN');
        $staleJob->handle($rainfallMock, $cycleService, app(SyncAlertService::class));

        // State tetap cycle_active_new RUNNING dan lock tetap aktif
        $state = $cycleService->getCycleState();
        $this->assertSame('cycle_active_new', $state['cycle_id']);
        $this->assertSame('RUNNING', $state['status']);

        $competingLock = Cache::lock(AppCycleSyncService::LOCK_KEY, 1);
        $this->assertFalse($competingLock->get(), 'Job usang tidak boleh melepas atomic lock milik siklus aktif.');
    }

    public function test_failed_ignores_stale_cycle_and_prevents_double_execution(): void
    {
        $cycleService = new AppCycleSyncService($this->tempStateFile, 300, 604800);
        $this->app->instance(AppCycleSyncService::class, $cycleService);

        $cycleService->resetCycle('cycle_current', 'TEST_SETUP');
        $cycleService->updateJobStatus('RUNNING', ['started_at' => now()->toIso8601String()]);
        $activeLock = $cycleService->acquireLock();
        $this->assertNotNull($activeLock);

        // 1. failed() dari job usang tidak boleh merusak cycle_current atau melepas lock
        $staleJob = new SyncRainfallJob('cycle_old', 'DASHBOARD_FIRST_OPEN');
        $staleJob->failed(new \RuntimeException('Stale failure'));

        $state = $cycleService->getCycleState();
        $this->assertSame('cycle_current', $state['cycle_id']);
        $this->assertSame('RUNNING', $state['status']);
        $this->assertFalse(Cache::lock(AppCycleSyncService::LOCK_KEY, 1)->get());

        // 2. failed() dari cycle_current hanya menandai FAILED satu kali & melepas lock
        $spyCycle = Mockery::mock(AppCycleSyncService::class, [$this->tempStateFile, 300, 604800])->makePartial();
        $spyCycle->shouldReceive('markSyncFailed')->once()->passthru();
        $spyCycle->shouldReceive('releaseLock')->once()->passthru();
        $this->app->instance(AppCycleSyncService::class, $spyCycle);

        $activeJob = new SyncRainfallJob('cycle_current', 'DASHBOARD_FIRST_OPEN');
        $activeJob->failed(new \RuntimeException('Primary failure'));
        // Panggilan kedua pada instance yang sama maupun instance baru saat status sudah FAILED harus di-skip
        $activeJob->failed(new \RuntimeException('Duplicate instance call'));
        $secondInstance = new SyncRainfallJob('cycle_current', 'DASHBOARD_FIRST_OPEN');
        $secondInstance->failed(new \RuntimeException('Duplicate status transition'));

        $afterState = $cycleService->getCycleState();
        $this->assertSame('FAILED', $afterState['status']);
        $this->assertSame('Primary failure', $afterState['last_error']);

        $reacquired = Cache::lock(AppCycleSyncService::LOCK_KEY, 1);
        $this->assertTrue($reacquired->get(), 'Lock harus dilepas setelah kegagalan siklus aktif.');
        $reacquired->release();
    }

    public function test_direct_handle_exception_releases_lock_and_marks_failed_once(): void
    {
        $spyCycle = Mockery::mock(AppCycleSyncService::class, [$this->tempStateFile, 300, 604800])->makePartial();
        $spyCycle->resetCycle('cycle_direct_err', 'TEST_SETUP');
        $lock = $spyCycle->acquireLock();
        $this->assertNotNull($lock);

        $spyCycle->shouldReceive('markSyncFailed')->once()->passthru();
        $spyCycle->shouldReceive('releaseLock')->once()->passthru();
        $this->app->instance(AppCycleSyncService::class, $spyCycle);

        $rainfallMock = Mockery::mock(RainfallDataService::class);
        $rainfallMock->shouldReceive('syncFromApi')->once()->andThrow(new \RuntimeException('Simulated API crash'));

        $job = new SyncRainfallJob('cycle_direct_err', 'DASHBOARD_FIRST_OPEN');

        try {
            $job->handle($rainfallMock, $spyCycle, app(SyncAlertService::class));
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Simulated API crash', $e->getMessage());
        }

        $state = $spyCycle->getCycleState();
        $this->assertSame('FAILED', $state['status']);
        $this->assertTrue(Cache::lock(AppCycleSyncService::LOCK_KEY, 1)->get());
    }

    public function test_dedicated_rainfall_sync_queue_drains_all_jobs_and_ignores_default_queue(): void
    {
        config(['queue.default' => 'database']);

        $cycleService = new AppCycleSyncService($this->tempStateFile, 300, 604800);
        $cycleService->resetCycle('cycle_active_drain', 'TEST_SETUP');
        $this->app->instance(AppCycleSyncService::class, $cycleService);

        $rainfallMock = Mockery::mock(RainfallDataService::class);
        $rainfallMock->shouldReceive('syncFromApi')->once()->andReturn([
            'status'           => 'SUCCESS',
            'synced_count'     => 22,
            'failed_count'     => 0,
            'total_indicators' => 22,
            'duration_sec'     => 1.2,
            'timestamp'        => now()->toIso8601String(),
        ]);
        $this->app->instance(RainfallDataService::class, $rainfallMock);

        $interpMock = Mockery::mock(RainfallInterpolationService::class);
        $interpMock->shouldReceive('generateInterpolation')->once()->andReturn(['tahun' => 2025]);
        $this->app->instance(RainfallInterpolationService::class, $interpMock);

        // Masukkan 1 job lain di queue 'default' yang tidak boleh disentuh
        DB::table('jobs')->insert([
            'queue'        => 'default',
            'payload'      => json_encode(['displayName' => 'OtherJob', 'job' => 'OtherJob', 'data' => []]),
            'attempts'     => 0,
            'reserved_at'  => null,
            'available_at' => time(),
            'created_at'   => time(),
        ]);

        // Masukkan 2 job di queue 'rainfall_sync': 1 usang + 1 aktif
        SyncRainfallJob::dispatch('cycle_stale_queued', 'DASHBOARD_FIRST_OPEN')->onQueue(AppCycleSyncService::SYNC_QUEUE);
        SyncRainfallJob::dispatch('cycle_active_drain', 'DASHBOARD_FIRST_OPEN')->onQueue(AppCycleSyncService::SYNC_QUEUE);

        $this->assertSame(2, DB::table('jobs')->where('queue', AppCycleSyncService::SYNC_QUEUE)->count());
        $this->assertSame(1, DB::table('jobs')->where('queue', 'default')->count());

        Artisan::call('queue:work', [
            'connection'        => 'database',
            '--queue'           => AppCycleSyncService::SYNC_QUEUE,
            '--stop-when-empty' => true,
            '--tries'           => 1,
            // Samakan dengan memory_limit PHPUnit agar hasil tidak bergantung pada
            // memori yang sudah terpakai oleh test sebelumnya dalam proses yang sama.
            '--memory'          => 512,
        ]);

        // Antrean rainfall_sync terkuras habis (0), sedangkan job di queue default tetap utuh (1)
        $this->assertSame(0, DB::table('jobs')->where('queue', AppCycleSyncService::SYNC_QUEUE)->count());
        $this->assertSame(1, DB::table('jobs')->where('queue', 'default')->count());

        $state = $cycleService->getCycleState();
        $this->assertSame('SUCCESS', $state['status']);
        $this->assertSame('cycle_active_drain', $state['cycle_id']);
        $this->assertSame(22, $state['synced_count']);
    }
}
