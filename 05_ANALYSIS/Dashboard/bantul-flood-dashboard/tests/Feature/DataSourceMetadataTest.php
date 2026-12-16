<?php

namespace Tests\Feature;

use App\Services\AppCycleSyncService;
use App\Services\RainfallDataService;
use App\Models\WfsSyncLog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Regresi Tahap P5: metadata sumber data terpusat pada PostgreSQL.
 */
class DataSourceMetadataTest extends TestCase
{
    private string $tempStateFile;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        DB::table('api_sync_logs')->delete();

        $this->tempStateFile = sys_get_temp_dir().'/bantul_meta_state_'.uniqid().'.json';
        $cycle = new AppCycleSyncService($this->tempStateFile);
        $cycle->markSyncCompleted([
            'status' => 'SUCCESS',
            'synced_count' => 22,
            'failed_count' => 0,
            'total_indicators' => 22,
            'duration_sec' => 1.0,
        ]);
        $this->app->singleton(AppCycleSyncService::class, fn () => $cycle);
    }

    protected function tearDown(): void
    {
        if (is_file($this->tempStateFile)) {
            @unlink($this->tempStateFile);
        }
        app(RainfallDataService::class)->clearCache();
        parent::tearDown();
    }

    private function logSync(string $idData, string $status, string $executedAt, int $httpStatus = 200): void
    {
        DB::table('api_sync_logs')->insert([
            'executed_at' => $executedAt,
            'id_data' => $idData,
            'kelompok' => 'Stasiun Pemantau',
            'http_status' => $httpStatus,
            'response_time_ms' => 10,
            'record_count' => 65,
            'sync_status' => $status,
            'fallback_used' => false,
            'error_message' => null,
            'payload_snapshot' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function rainfallEntry(array $sources): ?array
    {
        foreach ($sources as $source) {
            if ($source['source_name'] === 'Satu Data Bantul - Curah Hujan') {
                return $source;
            }
        }

        return null;
    }

    public function test_dashboard_exposes_data_source_metadata_contract(): void
    {
        $res = $this->getJson('/api/dashboard');
        $res->assertStatus(200);

        $sources = $res->json('meta.dataSources');
        $this->assertIsArray($sources);
        $this->assertGreaterThanOrEqual(6, count($sources));

        $allowed = [
            'SUCCESS', 'PARTIAL', 'FAILED', 'OUT_OF_SYNC', 'NO_SYNC_LOG',
            'STATIC_AVAILABLE', 'NO_DATA', 'METADATA_FILE_MISMATCH', 'DISABLED',
        ];

        foreach ($sources as $source) {
            foreach (['source_name', 'last_attempt', 'last_success', 'source_period', 'stored_period', 'status', 'record_count'] as $key) {
                $this->assertArrayHasKey($key, $source, "Field {$key} wajib ada pada metadata sumber.");
            }
            $this->assertContains($source['status'], $allowed, 'Status sumber tidak dikenal: '.$source['status']);
        }
    }

    public function test_rainfall_status_uses_postgres_sync_logs(): void
    {
        $executedAt = '2026-12-10 13:42:30';
        foreach (['1.03.0008', '1.03.0009', '9.29.0002'] as $id) {
            $this->logSync($id, 'SUCCESS', $executedAt);
        }

        $res = $this->getJson('/api/dashboard');
        $res->assertStatus(200);

        $entry = $this->rainfallEntry($res->json('meta.dataSources'));
        $this->assertNotNull($entry);
        $this->assertSame('SUCCESS', $entry['status']);
        $this->assertSame($executedAt, $entry['last_attempt']);
        $this->assertSame($executedAt, $entry['last_success']);
        $this->assertSame('2021–2025', $entry['stored_period']);
        $this->assertSame(1430, $entry['record_count']);
        $this->assertSame('postgres:api_sync_logs', $entry['metadata_source']);
    }

    public function test_rainfall_status_is_partial_when_some_indicators_fail(): void
    {
        $executedAt = '2026-12-10 14:00:00';
        $this->logSync('1.03.0008', 'SUCCESS', $executedAt);
        $this->logSync('1.03.0009', 'HTTP_ERROR', $executedAt, 500);

        $res = $this->getJson('/api/dashboard');
        $entry = $this->rainfallEntry($res->json('meta.dataSources'));

        $this->assertNotNull($entry);
        $this->assertSame('PARTIAL', $entry['status']);
        $this->assertSame(2, $entry['indicator_attempt_count']);
        $this->assertSame(1, $entry['indicator_success_count']);
    }

    public function test_settlement_metadata_reports_actual_coverage(): void
    {
        $res = $this->getJson('/api/dashboard');
        $sources = collect($res->json('meta.dataSources'));

        $kapanewon = $sources->firstWhere('source_name', 'WFS Geoportal - Permukiman Rawan (Kapanewon)');
        $this->assertNotNull($kapanewon);
        $this->assertSame('NO_SYNC_LOG', $kapanewon['status'], 'Belum ada riwayat sync WFS pada harness.');
        $this->assertSame('PARTIAL', $kapanewon['coverage_status']);
        $this->assertSame(2024, $kapanewon['latest_year']);
        $this->assertSame(13, $kapanewon['latest_year_covered']);
        $this->assertSame(17, $kapanewon['latest_year_total']);
        $this->assertSame(153, $kapanewon['record_count']);
        $this->assertSame('2016–2024', $kapanewon['stored_period']);

        $risk = $sources->firstWhere('source_name', 'WFS Geoportal - Risiko Banjir');
        $this->assertNotNull($risk);
        $this->assertSame('STATIC_AVAILABLE', $risk['coverage_status']);
        $this->assertSame(249, $risk['record_count']);
    }

    public function test_wfs_metadata_reflects_sync_history_and_cycle_status(): void
    {
        $riskEntry = fn (): ?array => collect($this->getJson('/api/dashboard')->json('meta.dataSources'))
            ->firstWhere('source_name', 'WFS Geoportal - Risiko Banjir');

        // Belum pernah sinkron.
        $entry = $riskEntry();
        $this->assertSame('NO_SYNC_LOG', $entry['status']);
        $this->assertNull($entry['last_attempt']);
        $this->assertSame('NO_SYNC_LOG', $entry['cycle_status']);

        // SUCCESS.
        $this->logWfs('trisk_banjir', 'SUCCESS', 'c1', '2026-12-10 10:00:00');
        $entry = $riskEntry();
        $this->assertSame('SUCCESS', $entry['status']);
        $this->assertSame('2026-12-10 10:00:00', (string) $entry['last_attempt']);
        $this->assertSame('SUCCESS', $entry['cycle_status']);

        // PARTIAL: satu layer sukses, satu gagal dalam siklus yang sama.
        $this->logWfs('trisk_banjir', 'SUCCESS', 'c2', '2026-12-10 11:00:00');
        $this->logWfs('permukiman_kapanewon', 'FAILED', 'c2', '2026-12-10 11:00:01');
        $entry = $riskEntry();
        $this->assertSame('SUCCESS', $entry['status']);
        $this->assertSame('PARTIAL', $entry['cycle_status']);

        // FAILED.
        $this->logWfs('trisk_banjir', 'FAILED', 'c3', '2026-12-10 12:00:00');
        $entry = $riskEntry();
        $this->assertSame('FAILED', $entry['status']);
        $this->assertSame('FAILED', $entry['cycle_status']);
    }

    private function logWfs(string $layer, string $status, string $cycleId, string $executedAt): void
    {
        WfsSyncLog::create([
            'cycle_id' => $cycleId,
            'executed_at' => $executedAt,
            'layer' => $layer,
            'type_name' => 'test:'.$layer,
            'status' => $status,
            'feature_count' => $status === 'SUCCESS' ? 1 : 0,
            'error_message' => $status === 'FAILED' ? 'simulasi gagal' : null,
        ]);
    }

    public function test_dashboard_still_responds_when_rainfall_source_is_unavailable(): void
    {
        \App\Models\FactCurahHujan::query()->delete();

        $emptyDir = sys_get_temp_dir().'/bantul_meta_empty_'.uniqid();
        @mkdir($emptyDir, 0755, true);
        $this->app->singleton(RainfallDataService::class, fn () => new RainfallDataService($emptyDir));

        try {
            $res = $this->getJson('/api/dashboard');
            $res->assertStatus(200);

            $entry = $this->rainfallEntry($res->json('meta.dataSources'));
            $this->assertNotNull($entry);
            $this->assertSame('NO_SYNC_LOG', $entry['status']);
            $this->assertSame(0, $entry['record_count']);
            $this->assertNull($entry['stored_period']);
            $this->assertIsArray($res->json('sources'));
        } finally {
            @rmdir($emptyDir);
        }
    }
}
