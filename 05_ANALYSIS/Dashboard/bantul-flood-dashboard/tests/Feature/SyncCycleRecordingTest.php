<?php

namespace Tests\Feature;

use App\Models\ApiSyncLog;
use App\Models\SyncCycle;
use App\Services\AppCycleSyncService;
use Tests\TestCase;

/**
 * Regresi Tahap P10A: pencatatan siklus sinkronisasi di PostgreSQL.
 */
class SyncCycleRecordingTest extends TestCase
{
    private string $tempStateFile;

    private AppCycleSyncService $cycleService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempStateFile = sys_get_temp_dir().'/bantul_sync_cycle_'.uniqid().'.json';
        $this->cycleService = new AppCycleSyncService($this->tempStateFile, 300, 604800);
    }

    protected function tearDown(): void
    {
        @unlink($this->tempStateFile);
        parent::tearDown();
    }

    public function test_success_cycle_is_recorded(): void
    {
        $this->cycleService->updateJobStatus('RUNNING', ['trigger_source' => 'TEST']);
        $this->cycleService->markSyncCompleted([
            'status' => 'SUCCESS',
            'synced_count' => 22,
            'failed_count' => 0,
            'total_indicators' => 22,
        ]);

        $cycle = SyncCycle::find($this->cycleService->getCycleState()['cycle_id']);

        $this->assertNotNull($cycle);
        $this->assertSame('SUCCESS', $cycle->status);
        $this->assertSame('SUCCESS', $cycle->rainfall_status);
        $this->assertSame(22, $cycle->synced_count);
        $this->assertSame(0, $cycle->failed_count);
        $this->assertNotNull($cycle->started_at);
        $this->assertNotNull($cycle->completed_at);
        $this->assertNull($cycle->error_message);
    }

    public function test_partial_cycle_is_not_recorded_as_success(): void
    {
        $this->cycleService->updateJobStatus('RUNNING', ['trigger_source' => 'TEST']);
        $this->cycleService->markSyncCompleted([
            'status' => 'PARTIAL',
            'synced_count' => 1,
            'failed_count' => 21,
            'total_indicators' => 22,
        ]);

        $state = $this->cycleService->getCycleState();
        $this->assertSame('PARTIAL', $state['status'], 'Status siklus tidak boleh menjadi SUCCESS.');

        $cycle = SyncCycle::find($state['cycle_id']);
        $this->assertSame('PARTIAL', $cycle->status);
        $this->assertSame('PARTIAL', $cycle->rainfall_status);
        $this->assertSame(1, $cycle->synced_count);
        $this->assertSame(21, $cycle->failed_count);
        $this->assertNotNull($cycle->error_message);
    }

    public function test_failed_cycle_is_recorded(): void
    {
        $this->cycleService->updateJobStatus('RUNNING', ['trigger_source' => 'TEST']);
        $this->cycleService->markSyncFailed('API tidak dapat dihubungi');

        $cycle = SyncCycle::find($this->cycleService->getCycleState()['cycle_id']);

        $this->assertSame('FAILED', $cycle->status);
        $this->assertSame('FAILED', $cycle->rainfall_status);
        $this->assertSame('API tidak dapat dihubungi', $cycle->error_message);
        $this->assertNotNull($cycle->completed_at);
    }

    public function test_historical_api_logs_without_cycle_id_remain_readable(): void
    {
        $legacy = ApiSyncLog::create([
            'executed_at' => '2026-11-16 02:48:06',
            'id_data' => '1.03.0008',
            'sync_status' => 'SUCCESS',
            'record_count' => 65,
        ]);
        $this->assertNull($legacy->cycle_id);

        $withCycle = ApiSyncLog::create([
            'cycle_id' => 'cycle_test_1',
            'executed_at' => now(),
            'id_data' => '1.03.0009',
            'sync_status' => 'SUCCESS',
            'record_count' => 65,
        ]);
        $this->assertSame('cycle_test_1', $withCycle->cycle_id);

        $this->assertSame(1, ApiSyncLog::whereNull('cycle_id')->count());
        $this->assertSame(1, ApiSyncLog::where('cycle_id', 'cycle_test_1')->count());
    }

    public function test_terminal_status_only_written_after_completion(): void
    {
        $this->cycleService->updateJobStatus('RUNNING', ['trigger_source' => 'TEST']);

        $cycle = SyncCycle::find($this->cycleService->getCycleState()['cycle_id']);
        $this->assertSame('RUNNING', $cycle->status);
        $this->assertNull($cycle->completed_at);

        $this->cycleService->markSyncCompleted(['synced_count' => 22, 'failed_count' => 0]);

        $cycle->refresh();
        $this->assertSame('SUCCESS', $cycle->status);
        $this->assertNotNull($cycle->completed_at);
    }

    public function test_resolve_terminal_status_rules(): void
    {
        $this->assertSame('SUCCESS', $this->cycleService->resolveTerminalStatus(['synced_count' => 22, 'failed_count' => 0]));
        $this->assertSame('PARTIAL', $this->cycleService->resolveTerminalStatus(['synced_count' => 1, 'failed_count' => 21]));
        $this->assertSame('FAILED', $this->cycleService->resolveTerminalStatus(['synced_count' => 0, 'failed_count' => 22]));
        $this->assertSame('PARTIAL', $this->cycleService->resolveTerminalStatus(['status' => 'PARTIAL', 'synced_count' => 22, 'failed_count' => 0]));
    }
}
