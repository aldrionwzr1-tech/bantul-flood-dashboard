<?php

namespace Tests\Feature;

use App\Jobs\SyncRainfallJob;
use App\Services\AppCycleSyncService;
use App\Services\RainfallDataService;
use App\Services\RainfallInterpolationService;
use App\Services\SyncAlertService;
use App\Services\WfsSyncService;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Mockery;
use Tests\TestCase;

class SchedulerAndTimezoneTest extends TestCase
{
    private string $tempStateFile;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempStateFile = sys_get_temp_dir().'/bantul_scheduler_test_'.uniqid().'.json';
        $this->app->singleton(AppCycleSyncService::class, fn () => new AppCycleSyncService($this->tempStateFile));
        Cache::lock(AppCycleSyncService::LOCK_KEY)->forceRelease();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Cache::lock(AppCycleSyncService::LOCK_KEY)->forceRelease();
        if (is_file($this->tempStateFile)) {
            @unlink($this->tempStateFile);
        }
        Mockery::close();
        parent::tearDown();
    }

    public function test_all_schedules_use_asia_jakarta_and_no_duplicate_interpolation_schedule(): void
    {
        $schedule = $this->app->make(Schedule::class);
        $events = $schedule->events();

        $syncEvents = array_values(array_filter(
            $events,
            fn ($event) => str_contains((string) $event->command, 'bantul:sync-rainfall')
        ));
        $interpEvents = array_values(array_filter(
            $events,
            fn ($event) => str_contains((string) $event->command, 'bantul:interpolate-rainfall')
        ));

        $this->assertCount(2, $syncEvents, 'Harus terdapat tepat 2 jadwal sync (mingguan dan bulanan).');
        $this->assertCount(0, $interpEvents, 'Tidak boleh ada jadwal terpisah bantul:interpolate-rainfall agar IDW tidak berjalan dua kali.');

        foreach ($syncEvents as $event) {
            $this->assertSame('Asia/Jakarta', $event->timezone);
        }

        $wfsEvents = array_values(array_filter(
            $events,
            fn ($event) => str_contains((string) $event->command, 'bantul:sync-wfs')
        ));
        $this->assertCount(1, $wfsEvents, 'Jadwal bantul:sync-wfs harus terdaftar tepat satu kali.');
        $this->assertSame('0 3 * * 0', $wfsEvents[0]->expression);
        $this->assertSame('Asia/Jakarta', $wfsEvents[0]->timezone);
        $this->assertTrue($wfsEvents[0]->withoutOverlapping);
        $this->assertTrue($wfsEvents[0]->runInBackground);
        $this->assertStringContainsString('--timeout=60', (string) $wfsEvents[0]->command);
        $this->assertSame(300, WfsSyncService::LOCK_TTL_SECONDS);
    }

    public function test_weekly_schedule_skips_when_first_day_of_month_is_monday(): void
    {
        $schedule = $this->app->make(Schedule::class);
        $weeklyEvent = collect($schedule->events())
            ->first(fn ($event) => str_contains((string) $event->command, 'bantul:sync-rainfall')
                && ! str_contains((string) $event->command, '--force'));

        $this->assertNotNull($weeklyEvent);

        // 2026-06-01 adalah hari Senin tanggal 1
        Carbon::setTestNow(Carbon::create(2026, 6, 1, 2, 0, 0, 'Asia/Jakarta'));
        $this->assertFalse($weeklyEvent->filtersPass($this->app), 'Jadwal mingguan harus dilewati pada tanggal 1 agar tidak bertabrakan dengan jadwal bulanan.');

        // 2026-06-08 adalah hari Senin tanggal 8
        Carbon::setTestNow(Carbon::create(2026, 6, 8, 2, 0, 0, 'Asia/Jakarta'));
        $this->assertTrue($weeklyEvent->filtersPass($this->app), 'Jadwal mingguan harus aktif pada hari Senin selain tanggal 1.');
    }

    public function test_sync_command_runs_idw_interpolation_once_after_sync_completes(): void
    {
        $rainfallMock = Mockery::mock(RainfallDataService::class);
        $rainfallMock->shouldReceive('syncFromApi')
            ->once()
            ->andReturn([
                'total_indicators' => 22,
                'synced_count'     => 22,
                'failed_count'     => 0,
                'duration_sec'     => 1.2,
                'timestamp'        => now()->toIso8601String(),
                'details'          => [],
            ]);

        $interpMock = Mockery::mock(RainfallInterpolationService::class);
        $interpMock->shouldReceive('generateInterpolation')
            ->once()
            ->andReturn([
                'success'       => true,
                'year'          => 2025,
                'station_count' => 11,
                'message'       => 'OK',
            ]);

        $alertMock = Mockery::mock(SyncAlertService::class);

        $this->app->instance(RainfallDataService::class, $rainfallMock);
        $this->app->instance(RainfallInterpolationService::class, $interpMock);
        $this->app->instance(SyncAlertService::class, $alertMock);

        $this->artisan('bantul:sync-rainfall', ['--no-alert' => true])
            ->assertExitCode(0);
    }

    public function test_lock_ttl_and_job_timeout_are_aligned_and_lock_releases_on_failure(): void
    {
        $job = new SyncRainfallJob('cycle_timeout_test', 'TEST');
        $this->assertSame(300, AppCycleSyncService::LOCK_TTL_SECONDS);
        $this->assertSame(180, $job->timeout);

        $rainfallMock = Mockery::mock(RainfallDataService::class);
        $rainfallMock->shouldReceive('syncFromApi')
            ->once()
            ->andThrow(new \RuntimeException('Simulasi timeout / gangguan jaringan'));

        $alertMock = Mockery::mock(SyncAlertService::class);
        $this->app->instance(RainfallDataService::class, $rainfallMock);
        $this->app->instance(SyncAlertService::class, $alertMock);

        $this->expectException(\RuntimeException::class);

        try {
            $this->artisan('bantul:sync-rainfall', ['--no-alert' => true]);
        } finally {
            $probeLock = Cache::lock(AppCycleSyncService::LOCK_KEY, 10);
            $this->assertTrue($probeLock->get(), 'Lock harus terlepas aman meskipun terjadi exception.');
            $probeLock->release();
        }
    }
}
