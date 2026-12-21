<?php

namespace Tests\Feature;

use App\Models\SyncCycle;
use App\Services\AppCycleSyncService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Regresi Tahap P14I.5B: cooldown 24 jam untuk Update Data manual.
 */
class UpdateDataCooldownTest extends TestCase
{
    private string $tempStateFile;

    private AppCycleSyncService $cycleService;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Carbon::setTestNow(Carbon::parse('2026-12-11 10:00:00', 'Asia/Jakarta'));

        $this->tempStateFile = sys_get_temp_dir().'/bantul_cooldown_'.uniqid().'.json';
        $this->cycleService = (new AppCycleSyncService($this->tempStateFile))->setAsyncMode(false);
        $this->app->singleton(AppCycleSyncService::class, fn () => $this->cycleService);
    }

    protected function tearDown(): void
    {
        $this->cycleService->releaseLock();
        @unlink($this->tempStateFile);
        Carbon::setTestNow();
        Cache::flush();
        parent::tearDown();
    }

    private function insertCycle(Carbon $completedAt, array $overrides = []): SyncCycle
    {
        return SyncCycle::create(array_merge([
            'cycle_id' => 'cycle_'.$completedAt->format('Ymd_His').'_'.substr(bin2hex(random_bytes(4)), 0, 8),
            'trigger_source' => 'MANUAL_BUTTON',
            'started_at' => $completedAt->copy()->subMinute(),
            'completed_at' => $completedAt,
            'status' => 'SUCCESS',
            'rainfall_status' => 'SUCCESS',
            'wfs_status' => 'SUCCESS',
            'idw_status' => 'SUCCESS',
            'synced_count' => 22,
            'failed_count' => 0,
        ], $overrides));
    }

    public function test_cooldown_active_before_24_hours_and_lock_released(): void
    {
        $this->insertCycle(now()->subHours(2));

        $result = $this->cycleService->startManualUpdate();

        $this->assertFalse($result['started']);
        $this->assertSame('COOLDOWN_ACTIVE', $result['reason']);
        $this->assertSame(22 * 3600, $result['remaining_seconds']);
        $this->assertSame('2026-12-12T08:00:00+07:00', $result['next_allowed_at']);
        $this->assertStringEndsWith('+07:00', $result['last_success_at']);

        // Lock harus sudah dilepas.
        $lock = $this->cycleService->acquireLock();
        $this->assertNotNull($lock);
        $this->cycleService->releaseLock($lock);
    }

    public function test_update_allowed_exactly_at_24_hours(): void
    {
        $this->insertCycle(now()->subHours(24));

        $result = $this->cycleService->startManualUpdate();

        $this->assertTrue($result['started']);
        $this->assertSame('PENDING', $result['status']);
    }

    public function test_partial_cycle_does_not_reset_cooldown(): void
    {
        $this->insertCycle(now()->subHours(25));
        $this->insertCycle(now()->subHour(), ['status' => 'PARTIAL', 'wfs_status' => 'PARTIAL']);

        $this->assertSame(
            now()->subHours(25)->toDateTimeString(),
            $this->cycleService->getLastFullSuccessAt()?->toDateTimeString()
        );

        $result = $this->cycleService->startManualUpdate();
        $this->assertTrue($result['started']);
    }

    public function test_partial_only_cycle_is_not_counted(): void
    {
        $this->insertCycle(now()->subHour(), ['status' => 'PARTIAL', 'wfs_status' => 'PARTIAL']);

        $this->assertNull($this->cycleService->getLastFullSuccessAt());
        $this->assertTrue($this->cycleService->getUpdateWindow()['can_update']);
    }

    public function test_cycle_with_skipped_idw_still_updates_cooldown(): void
    {
        $this->insertCycle(now()->subHours(2), ['idw_status' => 'SKIPPED']);

        $this->assertSame(
            now()->subHours(2)->toDateTimeString(),
            $this->cycleService->getLastFullSuccessAt()?->toDateTimeString()
        );

        $result = $this->cycleService->startManualUpdate();
        $this->assertFalse($result['started']);
        $this->assertSame('COOLDOWN_ACTIVE', $result['reason']);
        $this->assertSame(22 * 3600, $result['remaining_seconds']);
    }

    public function test_cycle_with_failed_rainfall_or_wfs_is_not_full_success(): void
    {
        $this->insertCycle(now()->subHours(2), ['rainfall_status' => 'PARTIAL']);
        $this->assertNull($this->cycleService->getLastFullSuccessAt());

        SyncCycle::query()->delete();
        $this->insertCycle(now()->subHours(2), ['wfs_status' => 'FAILED']);
        $this->assertNull($this->cycleService->getLastFullSuccessAt());
    }

    public function test_failed_or_incomplete_cycle_does_not_update_cooldown(): void
    {
        $this->insertCycle(now()->subHours(2), ['status' => 'FAILED']);
        $this->insertCycle(now()->subHours(3), ['completed_at' => null]);

        $this->assertNull($this->cycleService->getLastFullSuccessAt());
        $this->assertTrue($this->cycleService->getUpdateWindow()['can_update']);
    }

    public function test_first_open_cycle_without_wfs_and_idw_is_ignored(): void
    {
        $this->insertCycle(now()->subHour(), [
            'trigger_source' => 'DASHBOARD_FIRST_OPEN',
            'wfs_status' => null,
            'idw_status' => null,
        ]);

        $this->assertNull($this->cycleService->getLastFullSuccessAt());
        $this->assertTrue($this->cycleService->getUpdateWindow()['can_update']);
    }

    public function test_no_previous_success_allows_update(): void
    {
        $this->assertNull($this->cycleService->getLastFullSuccessAt());

        $result = $this->cycleService->startManualUpdate();
        $this->assertTrue($result['started']);
    }

    public function test_two_requests_do_not_create_two_cycles(): void
    {
        $first = $this->cycleService->startManualUpdate();
        $second = $this->cycleService->startManualUpdate();

        $this->assertTrue($first['started']);
        $this->assertFalse($second['started']);
        $this->assertSame('LOCK_ACTIVE', $second['reason']);
        $this->assertSame(1, SyncCycle::count());
    }

    public function test_status_endpoint_exposes_update_window(): void
    {
        $this->insertCycle(now()->subHours(2));

        $window = $this->getJson('/api/data-sources/status')->assertStatus(200)->json('updateWindow');

        $this->assertFalse($window['can_update']);
        $this->assertFalse($window['is_running']);
        $this->assertSame(22 * 3600, $window['remaining_seconds']);
        $this->assertSame('2026-12-12T08:00:00+07:00', $window['next_allowed_at']);

        $this->cycleService->updateJobStatus('RUNNING', ['trigger_source' => 'TEST']);
        $window = $this->getJson('/api/data-sources/status')->json('updateWindow');
        $this->assertTrue($window['is_running']);
        $this->assertFalse($window['can_update']);
    }

    public function test_post_update_returns_429_during_cooldown(): void
    {
        $this->insertCycle(now()->subHours(2));

        $res = $this->postJson('/api/data-sources/update');

        $res->assertStatus(429)
            ->assertJsonPath('reason', 'COOLDOWN_ACTIVE')
            ->assertJsonPath('remaining_seconds', 22 * 3600)
            ->assertHeader('Retry-After', (string) (22 * 3600));

        $this->assertSame(1, SyncCycle::count(), 'Tidak boleh ada siklus baru.');
    }

    public function test_timezone_is_consistently_asia_jakarta(): void
    {
        $this->assertSame('Asia/Jakarta', config('app.timezone'));

        $this->insertCycle(now()->subHour());

        $window = $this->cycleService->getUpdateWindow();
        $this->assertStringEndsWith('+07:00', $window['last_success_at']);
        $this->assertStringEndsWith('+07:00', $window['next_allowed_at']);
        $this->assertSame(23 * 3600, $window['remaining_seconds']);
    }
}
