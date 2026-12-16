<?php

namespace Tests\Unit;

use App\Services\AppCycleSyncService;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class AppCycleSyncServiceTtlTest extends TestCase
{
    protected string $testStateFile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->testStateFile = storage_path('app/test_app_cycle_ttl_state.json');
        @unlink($this->testStateFile);
        Cache::forget(AppCycleSyncService::CACHE_KEY);
        Cache::lock(AppCycleSyncService::LOCK_KEY, AppCycleSyncService::LOCK_TTL_SECONDS)->forceRelease();
    }

    protected function tearDown(): void
    {
        @unlink($this->testStateFile);
        Cache::forget(AppCycleSyncService::CACHE_KEY);
        Cache::lock(AppCycleSyncService::LOCK_KEY, AppCycleSyncService::LOCK_TTL_SECONDS)->forceRelease();
        parent::tearDown();
    }

    private function writeState(array $overrides): void
    {
        $base = [
            'cycle_id'         => 'cycle_ttl_test',
            'status'           => 'SUCCESS',
            'triggered_at'     => now()->subDays(1)->toIso8601String(),
            'started_at'       => now()->subDays(1)->toIso8601String(),
            'completed_at'     => now()->subDays(1)->toIso8601String(),
            'execution_mode'   => 'SYNCHRONOUS_TEST_MODE',
            'trigger_source'   => 'UNIT_TEST',
            'last_error'       => null,
            'retry_after'      => null,
            'synced_count'     => 22,
            'failed_count'     => 0,
            'total_indicators' => 22,
            'last_report'      => null,
        ];

        file_put_contents($this->testStateFile, json_encode(array_merge($base, $overrides)));
    }

    public function test_default_sync_ttl_constant_is_seven_days(): void
    {
        $this->assertSame(604800, AppCycleSyncService::DEFAULT_SYNC_TTL_SECONDS);
    }

    public function test_success_within_ttl_does_not_trigger_sync(): void
    {
        $this->writeState([
            'status'       => 'SUCCESS',
            'completed_at' => now()->subDays(3)->toIso8601String(),
        ]);

        $service = new AppCycleSyncService($this->testStateFile, 300);
        $this->assertFalse($service->shouldTriggerSync());
    }

    public function test_success_past_ttl_triggers_sync(): void
    {
        $this->writeState([
            'status'       => 'SUCCESS',
            'completed_at' => now()->subSeconds(AppCycleSyncService::DEFAULT_SYNC_TTL_SECONDS + 1)->toIso8601String(),
        ]);

        $service = new AppCycleSyncService($this->testStateFile, 300);
        $this->assertTrue($service->shouldTriggerSync());
    }

    public function test_completed_legacy_status_follows_same_ttl_rules(): void
    {
        $service = new AppCycleSyncService($this->testStateFile, 300);

        $this->writeState([
            'status'       => 'COMPLETED',
            'completed_at' => now()->subDays(2)->toIso8601String(),
        ]);
        $this->assertFalse($service->shouldTriggerSync());

        $this->writeState([
            'status'       => 'COMPLETED',
            'completed_at' => now()->subDays(8)->toIso8601String(),
        ]);
        $this->assertTrue($service->shouldTriggerSync());
    }

    public function test_failed_status_respects_cooldown_and_retry(): void
    {
        $service = new AppCycleSyncService($this->testStateFile, 300);

        $this->writeState([
            'status'      => 'FAILED',
            'retry_after' => now()->addSeconds(120)->toIso8601String(),
        ]);
        $this->assertFalse($service->shouldTriggerSync());

        $this->writeState([
            'status'      => 'FAILED',
            'retry_after' => now()->subSeconds(10)->toIso8601String(),
        ]);
        $this->assertTrue($service->shouldTriggerSync());
    }

    public function test_pending_and_running_with_active_lock_do_not_trigger_duplicate_sync(): void
    {
        $service = new AppCycleSyncService($this->testStateFile, 300);
        $lock = Cache::lock(AppCycleSyncService::LOCK_KEY, 60);
        $this->assertTrue($lock->get());

        try {
            $this->writeState([
                'status'       => 'PENDING',
                'triggered_at' => now()->subSeconds(10)->toIso8601String(),
            ]);
            $this->assertFalse($service->shouldTriggerSync());

            $this->writeState([
                'status'       => 'RUNNING',
                'triggered_at' => now()->subSeconds(20)->toIso8601String(),
            ]);
            $this->assertFalse($service->shouldTriggerSync());
        } finally {
            $lock->release();
        }
    }

    public function test_missing_or_invalid_completed_at_triggers_sync_safely(): void
    {
        $service = new AppCycleSyncService($this->testStateFile, 300);

        $this->writeState([
            'status'       => 'SUCCESS',
            'completed_at' => null,
        ]);
        $this->assertTrue($service->shouldTriggerSync());

        $this->writeState([
            'status'       => 'SUCCESS',
            'completed_at' => '',
        ]);
        $this->assertTrue($service->shouldTriggerSync());

        $this->writeState([
            'status'       => 'SUCCESS',
            'completed_at' => 'not-a-valid-date',
        ]);
        $this->assertTrue($service->shouldTriggerSync());
    }
}
