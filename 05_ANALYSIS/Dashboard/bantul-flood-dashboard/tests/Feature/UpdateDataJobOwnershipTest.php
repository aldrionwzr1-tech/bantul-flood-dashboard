<?php

namespace Tests\Feature;

use App\Jobs\UpdateDataJob;
use App\Models\SyncCycle;
use App\Services\AppCycleSyncService;
use App\Services\RainfallDataService;
use App\Services\RainfallInterpolationService;
use App\Services\WfsSyncService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

/**
 * Regresi Tahap P14I.3B: guard kepemilikan siklus dan heartbeat.
 */
class UpdateDataJobOwnershipTest extends TestCase
{
    private string $tempStateFile;

    private AppCycleSyncService $cycleService;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->tempStateFile = sys_get_temp_dir().'/bantul_ownership_'.uniqid().'.json';
        $this->cycleService = new AppCycleSyncService($this->tempStateFile);
    }

    protected function tearDown(): void
    {
        $this->cycleService->releaseLock();
        Mockery::close();
        @unlink($this->tempStateFile);
        parent::tearDown();
    }

    private function startCycle(): string
    {
        $this->assertNotNull($this->cycleService->acquireLock());
        $this->cycleService->updateJobStatus('PENDING', ['trigger_source' => 'TEST']);

        return $this->cycleService->getCycleState()['cycle_id'];
    }

    private function insertCycle(string $status, Carbon $at): string
    {
        $id = 'cycle_'.$at->format('Ymd_His').'_'.substr(bin2hex(random_bytes(4)), 0, 8);
        DB::table('sync_cycles')->insert([
            'cycle_id' => $id,
            'trigger_source' => 'TEST',
            'started_at' => $at,
            'completed_at' => null,
            'status' => $status,
            'synced_count' => 0,
            'failed_count' => 0,
            'created_at' => $at,
            'updated_at' => $at,
        ]);

        return $id;
    }

    public function test_job_stops_writing_after_losing_cycle_ownership(): void
    {
        $cycleId = $this->startCycle();

        $rainfall = Mockery::mock(RainfallDataService::class);
        $rainfall->shouldReceive('syncFromApi')->once()->andReturnUsing(function () {
            // Siklus baru mengambil alih saat sinkronisasi curah hujan berjalan.
            $this->cycleService->resetCycle(null, 'TEST_TAKEOVER');
            $this->assertNotNull($this->cycleService->acquireLock(), 'Siklus baru memegang lock.');

            return ['synced_count' => 22, 'failed_count' => 0, 'total_indicators' => 22, 'status' => 'SUCCESS'];
        });
        $rainfall->shouldNotReceive('clearCache');

        $wfs = Mockery::mock(WfsSyncService::class);
        $wfs->shouldNotReceive('syncLayers');
        $wfs->shouldNotReceive('acquireLock');

        $idw = Mockery::mock(RainfallInterpolationService::class);
        $idw->shouldNotReceive('generateInterpolation');

        (new UpdateDataJob($cycleId, ['rainfall', 'wfs']))->handle($rainfall, $wfs, $idw, $this->cycleService);

        $old = SyncCycle::find($cycleId);
        $this->assertSame('FAILED', $old->status);
        $this->assertStringContainsString('Kepemilikan', (string) $old->error_message);

        // Lock siklus baru tidak boleh dilepas oleh job lama.
        $this->assertNull($this->cycleService->acquireLock());
    }

    public function test_terminal_cycle_row_blocks_further_writes(): void
    {
        $cycleId = $this->startCycle();

        $rainfall = Mockery::mock(RainfallDataService::class);
        $rainfall->shouldReceive('syncFromApi')->once()->andReturnUsing(function () use ($cycleId) {
            // Simulasi rekonsiliasi menandai siklus FAILED saat job masih berjalan.
            SyncCycle::whereKey($cycleId)->update(['status' => 'FAILED']);

            return ['synced_count' => 22, 'failed_count' => 0, 'total_indicators' => 22, 'status' => 'SUCCESS'];
        });
        $rainfall->shouldNotReceive('clearCache');

        $wfs = Mockery::mock(WfsSyncService::class);
        $wfs->shouldNotReceive('syncLayers');
        $idw = Mockery::mock(RainfallInterpolationService::class);
        $idw->shouldNotReceive('generateInterpolation');

        (new UpdateDataJob($cycleId, ['rainfall', 'wfs']))->handle($rainfall, $wfs, $idw, $this->cycleService);

        $this->assertSame('FAILED', SyncCycle::find($cycleId)->status);
    }

    public function test_heartbeat_refreshes_timestamp_and_prevents_reconciliation(): void
    {
        $at = now()->subHour();
        $id = $this->insertCycle('RUNNING', $at);
        $this->cycleService->saveCycleState([
            'cycle_id' => $id,
            'status' => 'RUNNING',
            'started_at' => $at->toIso8601String(),
        ]);

        $this->assertTrue($this->cycleService->heartbeat($id));

        $this->assertSame([], $this->cycleService->reconcileStaleCycles());
        $this->assertSame('RUNNING', SyncCycle::find($id)->status);
    }

    public function test_heartbeat_rejects_mismatched_or_terminal_cycle(): void
    {
        $cycleId = $this->startCycle();

        $this->assertFalse($this->cycleService->heartbeat('cycle_lain'));

        $this->cycleService->updateJobStatus('FAILED');
        $this->assertFalse($this->cycleService->heartbeat($cycleId));
    }
}
