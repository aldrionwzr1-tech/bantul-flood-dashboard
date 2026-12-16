<?php

namespace Tests\Feature;

use App\Jobs\UpdateDataJob;
use App\Models\SyncCycle;
use App\Services\AppCycleSyncService;
use App\Services\RainfallDataService;
use App\Services\RainfallInterpolationService;
use App\Services\WfsSyncService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

/**
 * Regresi Tahap P10B: orkestrasi pembaruan data (tanpa API eksternal nyata).
 */
class UpdateDataJobTest extends TestCase
{
    private string $tempStateFile;

    private AppCycleSyncService $cycleService;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        $this->tempStateFile = sys_get_temp_dir().'/bantul_update_job_'.uniqid().'.json';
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

    public function test_success_marks_all_statuses_success(): void
    {
        $cycleId = $this->startCycle();

        $rainfall = Mockery::mock(RainfallDataService::class);
        $rainfall->shouldReceive('syncFromApi')->once()->andReturn([
            'synced_count' => 22, 'failed_count' => 0, 'total_indicators' => 22, 'status' => 'SUCCESS',
        ]);
        $rainfall->shouldReceive('clearCache')->once();

        $wfsLock = Cache::lock('test_wfs_lock_success', 60);
        $this->assertTrue($wfsLock->get());
        $wfs = Mockery::mock(WfsSyncService::class);
        $wfs->shouldReceive('acquireLock')->once()->andReturn($wfsLock);
        $wfs->shouldReceive('syncLayers')->once()->with(Mockery::on(
            fn (array $opts): bool => $opts['timeout'] === 60
                && $opts['total_timeout'] === 240
                && isset($opts['cycle_id'])
        ))->andReturn(['status' => 'SUCCESS']);
        $wfs->shouldReceive('releaseLock')->once();

        $idw = Mockery::mock(RainfallInterpolationService::class);
        $idw->shouldReceive('generateInterpolation')->once()->andReturn(['success' => true]);

        (new UpdateDataJob($cycleId, ['rainfall', 'wfs']))->handle($rainfall, $wfs, $idw, $this->cycleService);

        $cycle = SyncCycle::find($cycleId);
        $this->assertSame('SUCCESS', $cycle->status);
        $this->assertSame('SUCCESS', $cycle->rainfall_status);
        $this->assertSame('SUCCESS', $cycle->wfs_status);
        $this->assertSame('SUCCESS', $cycle->idw_status);
        $this->assertSame(22, $cycle->synced_count);
        $this->assertNotNull($cycle->completed_at);
    }

    public function test_partial_sources_mark_cycle_partial(): void
    {
        $cycleId = $this->startCycle();

        $rainfall = Mockery::mock(RainfallDataService::class);
        $rainfall->shouldReceive('syncFromApi')->once()->andReturn([
            'synced_count' => 1, 'failed_count' => 21, 'total_indicators' => 22, 'status' => 'PARTIAL',
        ]);
        $rainfall->shouldReceive('clearCache')->once();

        $wfsLock = Cache::lock('test_wfs_lock_partial', 60);
        $this->assertTrue($wfsLock->get());
        $wfs = Mockery::mock(WfsSyncService::class);
        $wfs->shouldReceive('acquireLock')->once()->andReturn($wfsLock);
        $wfs->shouldReceive('syncLayers')->once()->andReturn(['status' => 'PARTIAL']);
        $wfs->shouldReceive('releaseLock')->once();

        $idw = Mockery::mock(RainfallInterpolationService::class);
        $idw->shouldReceive('generateInterpolation')->once()->andReturn(['success' => true]);

        (new UpdateDataJob($cycleId, ['rainfall', 'wfs']))->handle($rainfall, $wfs, $idw, $this->cycleService);

        $cycle = SyncCycle::find($cycleId);
        $this->assertSame('PARTIAL', $cycle->status);
        $this->assertSame('PARTIAL', $cycle->rainfall_status);
        $this->assertSame('PARTIAL', $cycle->wfs_status);
    }

    public function test_failures_mark_cycle_failed_and_record_error(): void
    {
        $cycleId = $this->startCycle();

        $rainfall = Mockery::mock(RainfallDataService::class);
        $rainfall->shouldReceive('syncFromApi')->once()->andThrow(new \RuntimeException('API mati'));
        $rainfall->shouldReceive('clearCache')->once();

        $wfsLock = Cache::lock('test_wfs_lock_failed', 60);
        $this->assertTrue($wfsLock->get());
        $wfs = Mockery::mock(WfsSyncService::class);
        $wfs->shouldReceive('acquireLock')->once()->andReturn($wfsLock);
        $wfs->shouldReceive('syncLayers')->once()->andThrow(new \RuntimeException('WFS mati'));
        $wfs->shouldReceive('releaseLock')->once();

        $idw = Mockery::mock(RainfallInterpolationService::class);
        $idw->shouldNotReceive('generateInterpolation');

        (new UpdateDataJob($cycleId, ['rainfall', 'wfs']))->handle($rainfall, $wfs, $idw, $this->cycleService);

        $cycle = SyncCycle::find($cycleId);
        $this->assertSame('FAILED', $cycle->status);
        $this->assertSame('FAILED', $cycle->rainfall_status);
        $this->assertSame('FAILED', $cycle->wfs_status);
        $this->assertStringContainsString('API mati', (string) $cycle->error_message);
    }

    public function test_stale_job_is_ignored(): void
    {
        $cycleId = $this->startCycle();

        // Siklus baru dimulai (mis. lock lama kedaluwarsa), job lama tidak boleh mengubah status baru.
        $this->cycleService->resetCycle(null, 'TEST_STALE');

        $rainfall = Mockery::mock(RainfallDataService::class);
        $rainfall->shouldNotReceive('syncFromApi');
        $wfs = Mockery::mock(WfsSyncService::class);
        $idw = Mockery::mock(RainfallInterpolationService::class);

        (new UpdateDataJob($cycleId, ['rainfall']))->handle($rainfall, $wfs, $idw, $this->cycleService);

        $oldCycle = SyncCycle::find($cycleId);
        $this->assertSame('PENDING', $oldCycle->status);
        $this->assertNull($oldCycle->completed_at);
    }

    public function test_failed_rainfall_sync_keeps_existing_snapshot(): void
    {
        $jsonDir = sys_get_temp_dir().'/bantul_update_json_'.uniqid();
        @mkdir($jsonDir, 0755, true);
        $snapshot = $jsonDir.'/1_03_0008.json';
        file_put_contents($snapshot, json_encode([
            'status' => 'success',
            'data' => ['result' => [[
                'id_data' => '1.03.0008',
                'value' => [['year' => '2025', 'value' => '1.000,00', 'status' => 'tetap']],
            ]]],
        ]));

        Http::fake([
            'https://data.bantulkab.go.id/api/indikator/*' => Http::response('Server Error', 500),
        ]);

        $cycleId = $this->startCycle();
        $rainfall = new RainfallDataService($jsonDir);
        $wfs = Mockery::mock(WfsSyncService::class);
        $idw = Mockery::mock(RainfallInterpolationService::class);
        $idw->shouldNotReceive('generateInterpolation');

        try {
            (new UpdateDataJob($cycleId, ['rainfall']))->handle($rainfall, $wfs, $idw, $this->cycleService);

            $this->assertFileExists($snapshot, 'Snapshot lama tidak boleh terhapus saat API gagal.');
            $cycle = SyncCycle::find($cycleId);
            $this->assertSame('FAILED', $cycle->status);
            $this->assertSame('FAILED', $cycle->rainfall_status);
            $this->assertSame('SKIPPED', $cycle->wfs_status);
        } finally {
            foreach (glob($jsonDir.'/*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($jsonDir);
        }
    }
}
