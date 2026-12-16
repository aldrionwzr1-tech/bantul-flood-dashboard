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
 * Regresi Tahap P11A: keandalan siklus manual update.
 */
class SyncCycleReliabilityTest extends TestCase
{
    private string $tempStateFile;

    private AppCycleSyncService $cycleService;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->tempStateFile = sys_get_temp_dir().'/bantul_reliability_'.uniqid().'.json';
        $this->cycleService = new AppCycleSyncService($this->tempStateFile);
    }

    protected function tearDown(): void
    {
        $this->cycleService->releaseLock();
        Mockery::close();
        @unlink($this->tempStateFile);
        parent::tearDown();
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
            'rainfall_status' => null,
            'wfs_status' => null,
            'idw_status' => null,
            'synced_count' => 0,
            'failed_count' => 0,
            'error_message' => null,
            'created_at' => $at,
            'updated_at' => $at,
        ]);

        return $id;
    }

    public function test_stale_cycle_is_reconciled_when_lock_is_free(): void
    {
        $id = $this->insertCycle('PENDING', now()->subHour());
        $this->cycleService->saveCycleState([
            'cycle_id' => $id,
            'status' => 'PENDING',
            'started_at' => now()->subHour()->toIso8601String(),
        ]);

        $result = $this->cycleService->reconcileStaleCycles();

        $this->assertContains($id, $result);
        $cycle = SyncCycle::find($id);
        $this->assertSame('FAILED', $cycle->status);
        $this->assertStringContainsString('basi', strtolower((string) $cycle->error_message));
        $this->assertSame('FAILED', $this->cycleService->getCycleState()['status']);
    }

    public function test_active_cycle_is_not_reconciled_when_lock_is_held(): void
    {
        $id = $this->insertCycle('RUNNING', now()->subHour());
        $lock = $this->cycleService->acquireLock();
        $this->assertNotNull($lock);

        $result = $this->cycleService->reconcileStaleCycles();

        $this->assertSame([], $result);
        $this->assertSame('RUNNING', SyncCycle::find($id)->status);
    }

    public function test_recent_cycle_is_not_reconciled(): void
    {
        $id = $this->insertCycle('PENDING', now());

        $this->assertSame([], $this->cycleService->reconcileStaleCycles());
        $this->assertSame('PENDING', SyncCycle::find($id)->status);
    }

    public function test_failed_job_does_not_release_newer_cycle_lock(): void
    {
        $oldCycle = $this->insertCycle('RUNNING', now()->subMinutes(10));
        $lockOld = $this->cycleService->acquireLock();
        $this->assertNotNull($lockOld);
        $this->cycleService->saveCycleState(['cycle_id' => $oldCycle, 'status' => 'RUNNING']);

        // Siklus baru mengambil alih setelah lock lama dilepas.
        $this->cycleService->releaseLock($lockOld);
        $newCycle = $this->insertCycle('RUNNING', now());
        $this->cycleService->saveCycleState(['cycle_id' => $newCycle, 'status' => 'RUNNING']);
        $lockNew = $this->cycleService->acquireLock();
        $this->assertNotNull($lockNew);

        (new UpdateDataJob($oldCycle, ['rainfall']))->failed(new \RuntimeException('job lama gagal'));

        $this->assertNull($this->cycleService->acquireLock(), 'Lock siklus baru harus tetap dipegang.');
        $this->assertSame($newCycle, $this->cycleService->getCycleState()['cycle_id']);
        $this->assertSame('FAILED', SyncCycle::find($oldCycle)->status);
    }

    public function test_cancelled_job_does_not_process_sources(): void
    {
        $id = $this->insertCycle('FAILED', now());
        $this->cycleService->saveCycleState(['cycle_id' => $id, 'status' => 'FAILED']);

        $rainfall = Mockery::mock(RainfallDataService::class);
        $rainfall->shouldNotReceive('syncFromApi');
        $wfs = Mockery::mock(WfsSyncService::class);
        $wfs->shouldNotReceive('syncLayers');
        $idw = Mockery::mock(RainfallInterpolationService::class);
        $idw->shouldNotReceive('generateInterpolation');

        (new UpdateDataJob($id, ['rainfall', 'wfs']))->handle($rainfall, $wfs, $idw, $this->cycleService);

        $this->assertSame('FAILED', SyncCycle::find($id)->status);
    }
}
