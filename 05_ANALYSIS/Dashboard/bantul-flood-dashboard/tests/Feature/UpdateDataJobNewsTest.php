<?php

namespace Tests\Feature;

use App\Jobs\UpdateDataJob;
use App\Models\UpdateNews;
use App\Services\AppCycleSyncService;
use App\Services\RainfallDataService;
use App\Services\RainfallInterpolationService;
use App\Services\WfsSyncService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

/**
 * Regresi Tahap P14I.5G: integrasi deteksi perubahan WFS/IDW ke berita.
 */
class UpdateDataJobNewsTest extends TestCase
{
    private string $tempStateFile;

    private AppCycleSyncService $cycleService;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->tempStateFile = sys_get_temp_dir().'/bantul_news_'.uniqid().'.json';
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

    private function wfsLock(): object
    {
        $lock = Cache::lock('test_wfs_news_lock', 60);
        $this->assertTrue($lock->get());

        return $lock;
    }

    public function test_job_publishes_news_with_wfs_and_idw_changes(): void
    {
        $cycleId = $this->startCycle();
        $target = DB::table('fact_curah_hujan_interpolasi')
            ->where('tahun', 2025)
            ->where('tingkat_wilayah', 'KAPANEWON')
            ->where('wilayah', 'Bantul')
            ->first();
        $this->assertNotNull($target);

        $rainfall = Mockery::mock(RainfallDataService::class);
        $rainfall->shouldReceive('syncFromApi')->once()->andReturn([
            'synced_count' => 22, 'failed_count' => 0, 'total_indicators' => 22, 'status' => 'SUCCESS',
            'change_summary' => ['count' => 2, 'indicators_changed' => 1, 'years' => [2026], 'by_indicator' => []],
        ]);
        $rainfall->shouldReceive('clearCache')->once();

        $lock = $this->wfsLock();
        $wfs = Mockery::mock(WfsSyncService::class);
        $wfs->shouldReceive('acquireLock')->once()->andReturn($lock);
        $wfs->shouldReceive('syncLayers')->once()->andReturn([
            'status' => 'SUCCESS',
            'layers' => [
                'permukiman_kalurahan' => ['status' => 'SUCCESS', 'inserted' => 1, 'updated' => 2, 'deleted' => 0, 'unchanged' => 5],
                'trisk_banjir' => ['status' => 'FAILED', 'inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0],
            ],
        ]);
        $wfs->shouldReceive('releaseLock')->once();

        $idw = Mockery::mock(RainfallInterpolationService::class);
        $idw->shouldReceive('generateInterpolation')->once()->andReturnUsing(function () use ($target) {
            DB::table('fact_curah_hujan_interpolasi')->where('id', $target->id)->update(['curah_hujan_estimasi_mm' => 999.99]);

            return ['success' => true, 'year' => 2025];
        });

        (new UpdateDataJob($cycleId, ['rainfall', 'wfs']))->handle($rainfall, $wfs, $idw, $this->cycleService);

        $this->assertSame(1, UpdateNews::count());
        $news = UpdateNews::first();
        $this->assertSame('SUCCESS', $news->status);
        $this->assertSame(2, $news->details['rainfall']['count']);
        $this->assertSame(3, $news->details['wfs']['total']);
        $this->assertArrayHasKey('permukiman_kalurahan', $news->details['wfs']['layers']);
        $this->assertArrayNotHasKey('trisk_banjir', $news->details['wfs']['layers']);
        $this->assertTrue($news->idw_changed);
        $this->assertSame(1, $news->details['idw']['baris_berubah']);
        $this->assertSame(2025, $news->details['idw']['tahun']);
    }

    public function test_job_does_not_publish_without_verified_changes(): void
    {
        $cycleId = $this->startCycle();

        $rainfall = Mockery::mock(RainfallDataService::class);
        $rainfall->shouldReceive('syncFromApi')->once()->andReturn([
            'synced_count' => 22, 'failed_count' => 0, 'total_indicators' => 22, 'status' => 'SUCCESS',
            'change_summary' => ['count' => 0, 'indicators_changed' => 0, 'years' => [], 'by_indicator' => []],
        ]);
        $rainfall->shouldReceive('clearCache')->once();

        $lock = $this->wfsLock();
        $wfs = Mockery::mock(WfsSyncService::class);
        $wfs->shouldReceive('acquireLock')->once()->andReturn($lock);
        $wfs->shouldReceive('syncLayers')->once()->andReturn([
            'status' => 'SUCCESS',
            'layers' => ['permukiman_kalurahan' => ['status' => 'SUCCESS', 'inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 75]],
        ]);
        $wfs->shouldReceive('releaseLock')->once();

        $idw = Mockery::mock(RainfallInterpolationService::class);
        $idw->shouldReceive('generateInterpolation')->once()->andReturn(['success' => true, 'year' => 2025]);

        (new UpdateDataJob($cycleId, ['rainfall', 'wfs']))->handle($rainfall, $wfs, $idw, $this->cycleService);

        $this->assertSame(0, UpdateNews::count());
    }
}
