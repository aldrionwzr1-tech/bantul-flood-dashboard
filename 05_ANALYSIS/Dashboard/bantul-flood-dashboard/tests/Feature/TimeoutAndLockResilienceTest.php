<?php

namespace Tests\Feature;

use App\Jobs\SyncRainfallJob;
use App\Services\AppCycleSyncService;
use App\Services\RainfallDataService;
use App\Services\SyncAlertService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class TimeoutAndLockResilienceTest extends TestCase
{
    private string $tempStateFile;
    private string $tempJsonDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempStateFile = sys_get_temp_dir().'/bantul_timeout_state_'.uniqid().'.json';
        $this->tempJsonDir = sys_get_temp_dir().'/bantul_timeout_json_'.uniqid();
        @mkdir($this->tempJsonDir, 0755, true);

        $this->app->singleton(AppCycleSyncService::class, fn () => new AppCycleSyncService($this->tempStateFile));
        Cache::lock(AppCycleSyncService::LOCK_KEY)->forceRelease();
    }

    protected function tearDown(): void
    {
        Cache::lock(AppCycleSyncService::LOCK_KEY)->forceRelease();
        if (is_file($this->tempStateFile)) {
            @unlink($this->tempStateFile);
        }
        if (is_dir($this->tempJsonDir)) {
            foreach (glob($this->tempJsonDir.'/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($this->tempJsonDir);
        }
        Mockery::close();
        parent::tearDown();
    }

    public function test_timeout_and_lock_constants_have_safe_headroom(): void
    {
        $job = new SyncRainfallJob('cycle_budget_test', 'TEST');

        $this->assertSame(10, (int) config('bantul.satu_data_timeout'));
        $this->assertSame(10, RainfallDataService::DEFAULT_HTTP_TIMEOUT_SECONDS);
        $this->assertSame(2, RainfallDataService::DEFAULT_MAX_RETRIES);
        $this->assertSame(150, RainfallDataService::DEFAULT_MAX_SYNC_SECONDS);
        $this->assertSame(300, AppCycleSyncService::LOCK_TTL_SECONDS);
        $this->assertSame(180, $job->timeout);
        $this->assertLessThan(AppCycleSyncService::LOCK_TTL_SECONDS, RainfallDataService::DEFAULT_MAX_SYNC_SECONDS);

        // Anggaran UpdateDataJob: job < worker < retry_after, dan lock > job.
        $updateJob = new \App\Jobs\UpdateDataJob('cycle_timeout_probe');
        $this->assertSame(230, $updateJob->timeout);
        $this->assertSame(235, AppCycleSyncService::WORKER_TIMEOUT_SECONDS);
        $this->assertLessThan(240, $updateJob->timeout, 'Job timeout harus < retry_after sampai .env disetujui berubah.');
        $this->assertLessThan(AppCycleSyncService::WORKER_TIMEOUT_SECONDS, $updateJob->timeout);
        $this->assertLessThan(AppCycleSyncService::LOCK_TTL_SECONDS, $updateJob->timeout);
    }

    public function test_slow_or_timing_out_endpoints_trigger_retry_and_preserve_remaining_indicators(): void
    {
        $attemptsByEndpoint = [];

        Http::fake(function ($request) use (&$attemptsByEndpoint) {
            $path = parse_url($request->url(), PHP_URL_PATH) ?: '';
            $attemptsByEndpoint[$path] = ($attemptsByEndpoint[$path] ?? 0) + 1;

            if (str_ends_with($path, '/1.03.0008')) {
                throw new ConnectionException('cURL error 28: Operation timed out after 10000 milliseconds');
            }

            return Http::response([
                'status' => true,
                'data'   => [],
            ], 200);
        });

        $service = new RainfallDataService($this->tempJsonDir);
        $result = $service->syncFromApi([
            'timeout'           => 10,
            'delay_ms'          => 0,
            'max_retries'       => 2,
            'max_total_seconds' => 150,
        ]);

        // Endpoint 1.03.0008 harus dicoba 2 kali (1 initial + 1 retry)
        $this->assertSame(2, $attemptsByEndpoint['/api/indikator/1.03.0008'] ?? 0);
        $this->assertSame(22, $result['total_indicators']);
        $this->assertGreaterThanOrEqual(1, $result['failed_count']);
    }

    public function test_sync_stops_cleanly_when_max_total_seconds_budget_is_reached(): void
    {
        Http::fake([
            '*' => Http::response(['status' => true, 'data' => []], 500),
        ]);

        $service = new RainfallDataService($this->tempJsonDir);
        $result = $service->syncFromApi([
            'timeout'           => 2,
            'delay_ms'          => 600,
            'max_retries'       => 1,
            'max_total_seconds' => 1,
        ]);

        $this->assertSame(22, $result['total_indicators']);
        $this->assertSame(22, $result['failed_count']);

        $budgetExceeded = array_filter(
            $result['details'],
            fn (array $d) => str_contains((string) ($d['message'] ?? ''), 'Batas waktu total sinkronisasi')
        );
        $this->assertNotEmpty($budgetExceeded, 'Indikator sisa harus dilewati bersih ketika budget waktu tercapai.');
    }

    public function test_second_process_cannot_acquire_lock_while_first_is_active(): void
    {
        $cycleService = app(AppCycleSyncService::class);
        $lock = $cycleService->acquireLock();
        $this->assertNotNull($lock);

        try {
            $firstOpenResult = $cycleService->checkAndTriggerOnFirstOpen();
            $this->assertFalse($firstOpenResult['triggered']);

            $this->artisan('bantul:sync-rainfall', ['--no-alert' => true])
                ->assertExitCode(0);
        } finally {
            $cycleService->releaseLock($lock);
        }
    }

    public function test_lock_is_released_on_api_failure_and_exception(): void
    {
        $cycleService = app(AppCycleSyncService::class);

        $rainfallMock = Mockery::mock(RainfallDataService::class);
        $rainfallMock->shouldReceive('syncFromApi')
            ->once()
            ->andReturn([
                'status'           => 'FAILED',
                'total_indicators' => 22,
                'synced_count'     => 0,
                'failed_count'     => 22,
                'duration_sec'     => 5.0,
                'timestamp'        => now()->toIso8601String(),
                'details'          => [],
            ]);

        $alertMock = Mockery::mock(SyncAlertService::class);
        $alertMock->shouldReceive('sendFailureAlert')->zeroOrMoreTimes();

        $this->app->instance(RainfallDataService::class, $rainfallMock);
        $this->app->instance(SyncAlertService::class, $alertMock);

        $this->artisan('bantul:sync-rainfall', ['--no-alert' => true])
            ->assertExitCode(1);

        $this->assertSame('FAILED', $cycleService->getCycleState()['status']);

        $probeLock = Cache::lock(AppCycleSyncService::LOCK_KEY, 10);
        $this->assertTrue($probeLock->get(), 'Lock harus dilepaskan setelah kegagalan total API.');
        $probeLock->release();
    }
}
