<?php

namespace Tests\Feature;

use App\Jobs\UpdateDataJob;
use App\Models\SyncCycle;
use App\Services\AppCycleSyncService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Regresi Tahap P10B: endpoint backend pembaruan data manual.
 */
class DataSourceUpdateEndpointTest extends TestCase
{
    private string $tempStateFile;

    private AppCycleSyncService $cycleService;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Queue::fake();

        $this->tempStateFile = sys_get_temp_dir().'/bantul_update_endpoint_'.uniqid().'.json';
        $this->cycleService = (new AppCycleSyncService($this->tempStateFile))->setAsyncMode(false);
        $this->app->singleton(AppCycleSyncService::class, fn () => $this->cycleService);
        config(['bantul.manual_update_token' => '']);
    }

    protected function tearDown(): void
    {
        $this->cycleService->releaseLock();
        @unlink($this->tempStateFile);
        parent::tearDown();
    }

    public function test_post_update_starts_cycle_and_returns_accepted(): void
    {
        $res = $this->postJson('/api/data-sources/update', ['sources' => ['rainfall', 'wfs']]);

        $res->assertStatus(202)
            ->assertJsonPath('started', true)
            ->assertJsonPath('status', 'PENDING')
            ->assertJsonPath('sources', ['rainfall', 'wfs'])
            ->assertJsonStructure(['cycle_id', 'execution_mode', 'sources']);

        $cycle = SyncCycle::find($res->json('cycle_id'));
        $this->assertNotNull($cycle);
        $this->assertSame('PENDING', $cycle->status);
    }

    public function test_post_update_dispatches_job_when_worker_can_be_spawned(): void
    {
        $service = new class($this->tempStateFile) extends AppCycleSyncService {
            protected function spawnQueueWorker(): array
            {
                return ['success' => true, 'mode' => 'TEST_WORKER'];
            }
        };
        $service->setAsyncMode(true);
        $this->app->singleton(AppCycleSyncService::class, fn () => $service);
        $this->cycleService = $service;

        $res = $this->postJson('/api/data-sources/update');

        $res->assertStatus(202)->assertJsonPath('execution_mode', 'TEST_WORKER');
        Queue::assertPushed(UpdateDataJob::class, fn (UpdateDataJob $job): bool => $job->cycleId === $res->json('cycle_id'));
    }

    public function test_post_update_returns_409_when_cycle_is_running(): void
    {
        $lock = $this->cycleService->acquireLock();
        $this->assertNotNull($lock);

        $res = $this->postJson('/api/data-sources/update');

        $res->assertStatus(409)->assertJsonPath('started', false)->assertJsonPath('reason', 'LOCK_ACTIVE');
    }

    public function test_post_update_returns_503_when_worker_dispatch_fails(): void
    {
        $service = new class($this->tempStateFile) extends AppCycleSyncService {
            protected function spawnQueueWorker(): array
            {
                return ['success' => false, 'mode' => 'FAILED_TO_SPAWN_WORKER'];
            }
        };
        $service->setAsyncMode(true);
        $this->app->singleton(AppCycleSyncService::class, fn () => $service);
        $this->cycleService = $service;

        $res = $this->postJson('/api/data-sources/update');

        $res->assertStatus(503)
            ->assertJsonPath('started', false)
            ->assertJsonPath('reason', 'DISPATCH_FAILED')
            ->assertJsonPath('status', 'FAILED');

        $cycle = SyncCycle::find($res->json('cycle_id'));
        $this->assertSame('FAILED', $cycle->status);

        // Lock harus dilepas saat dispatch gagal.
        $this->assertNotNull($this->cycleService->acquireLock());
    }

    public function test_post_update_validates_sources(): void
    {
        $this->postJson('/api/data-sources/update', ['sources' => ['unknown']])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['sources.0']);

        $this->postJson('/api/data-sources/update', ['sources' => []])
            ->assertStatus(422);
    }

    public function test_post_update_requires_token_when_configured(): void
    {
        config(['bantul.manual_update_token' => 'rahasia-uji']);

        $this->postJson('/api/data-sources/update')->assertStatus(401);

        $this->postJson('/api/data-sources/update', [], ['X-Update-Token' => 'rahasia-uji'])
            ->assertStatus(202);
    }

    public function test_post_update_is_throttled(): void
    {
        // Permintaan pertama memulai siklus; lock membuat sisanya 409 hingga throttle 429.
        $this->postJson('/api/data-sources/update')->assertStatus(202);
        for ($i = 2; $i <= 6; $i++) {
            $this->postJson('/api/data-sources/update')->assertStatus(409);
        }
        $this->postJson('/api/data-sources/update')->assertStatus(429);
    }

    public function test_status_endpoint_returns_postgres_cycle_and_sources(): void
    {
        $res = $this->getJson('/api/data-sources/status');
        $res->assertStatus(200)->assertJsonStructure(['server_time', 'cycle', 'sources']);
        $this->assertNull($res->json('cycle'));
        $this->assertGreaterThanOrEqual(6, count($res->json('sources')));

        $this->cycleService->updateJobStatus('RUNNING', ['trigger_source' => 'TEST']);
        $cycleId = $this->cycleService->getCycleState()['cycle_id'];

        $res = $this->getJson('/api/data-sources/status');
        $this->assertSame($cycleId, $res->json('cycle.cycle_id'));
        $this->assertSame('RUNNING', $res->json('cycle.status'));
    }
}
