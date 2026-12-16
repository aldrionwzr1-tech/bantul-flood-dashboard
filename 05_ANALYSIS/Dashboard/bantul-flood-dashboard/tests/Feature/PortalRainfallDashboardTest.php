<?php

namespace Tests\Feature;

use App\Models\PortalRainfallFetch;
use App\Services\AppCycleSyncService;
use App\Services\PortalRainfallDataService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Regresi Tahap P14E: integrasi portal ke payload dashboard tanpa mengubah data resmi.
 */
class PortalRainfallDashboardTest extends TestCase
{
    private string $tempStateFile;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['bantul.portal_rainfall_enabled' => false]);

        $this->tempStateFile = sys_get_temp_dir().'/bantul_portal_state_'.uniqid().'.json';
        $cycle = new AppCycleSyncService($this->tempStateFile);
        $cycle->markSyncCompleted([
            'status' => 'SUCCESS', 'synced_count' => 22, 'failed_count' => 0, 'total_indicators' => 22, 'duration_sec' => 1.0,
        ]);
        $this->app->singleton(AppCycleSyncService::class, fn () => $cycle);
    }

    protected function tearDown(): void
    {
        @unlink($this->tempStateFile);
        Cache::flush();
        parent::tearDown();
    }

    private function makeFetch(string $idData, string $sha, string $fetchedAt, string $calibration = 'PASS'): PortalRainfallFetch
    {
        return PortalRainfallFetch::create([
            'id_data' => $idData,
            'instansi_code' => '10300',
            'source_url' => 'https://portal.test/search/detail?data_id='.$idData,
            'html_sha256' => $sha,
            'http_status' => 200,
            'byte_length' => 100,
            'fetched_at' => $fetchedAt,
            'parser_version' => 'v1',
            'structure_status' => 'VALID',
            'calibration_status' => $calibration,
            'calibration_detail' => ['status' => $calibration],
        ]);
    }

    private function seedPortalData(): PortalRainfallFetch
    {
        $fetch = $this->makeFetch('1.03.0013', str_repeat('c', 64), '2026-12-11 10:00:00');
        $fetch->values()->createMany([
            ['id_data' => '1.03.0013', 'data_id_detail' => '1.03.0013.001', 'tahun' => 2026, 'bulan' => 1, 'nilai' => 445.9, 'status_raw' => 'tetap', 'status_normalized' => 'tetap', 'is_missing' => false, 'is_zero' => false, 'period_type' => 'BULANAN'],
            ['id_data' => '1.03.0013', 'data_id_detail' => '1.03.0013.007', 'tahun' => 2026, 'bulan' => 7, 'nilai' => 0, 'status_raw' => 'tetap', 'status_normalized' => 'tetap', 'is_missing' => false, 'is_zero' => true, 'period_type' => 'BULANAN'],
            ['id_data' => '1.03.0013', 'data_id_detail' => '1.03.0013.011', 'tahun' => 2026, 'bulan' => 11, 'nilai' => null, 'status_raw' => null, 'status_normalized' => null, 'is_missing' => true, 'is_zero' => false, 'period_type' => 'BULANAN'],
        ]);

        return $fetch;
    }

    public function test_disabled_portal_keeps_official_payload_unchanged(): void
    {
        $first = $this->getJson('/api/dashboard')->assertStatus(200)->json();
        $this->assertSame('DISABLED', $first['sources']['portalRainfall']['status']);
        $this->assertFalse($first['sources']['portalRainfall']['available']);
        $this->assertSame([], $first['sources']['portalRainfall']['years']);

        // Aktifkan tanpa data: bagian resmi harus identik.
        config(['bantul.portal_rainfall_enabled' => true]);
        $second = $this->getJson('/api/dashboard')->assertStatus(200)->json();

        $this->assertSame('NO_DATA', $second['sources']['portalRainfall']['status']);
        $this->assertSame([], $second['sources']['portalRainfall']['years']);
        $this->assertSame(json_encode($first['analytics']['annual']), json_encode($second['analytics']['annual']));
        $this->assertSame(count($first['sources']['areaRainfallEstimates']), count($second['sources']['areaRainfallEstimates']));
        $this->assertSame($first['geospatial']['layers']['rainfall']['period'], $second['geospatial']['layers']['rainfall']['period']);
    }

    public function test_portal_data_is_separate_partial_and_distinguishes_missing_from_zero(): void
    {
        $this->seedPortalData();
        $baseline = $this->getJson('/api/dashboard')->json();

        config(['bantul.portal_rainfall_enabled' => true]);
        $payload = $this->getJson('/api/dashboard')->assertStatus(200)->json();

        $portal = $payload['sources']['portalRainfall'];
        $this->assertTrue($portal['available']);
        $this->assertSame([2026], $portal['years']);
        $this->assertSame('PARTIAL', $portal['year_status']['2026']);
        $this->assertSame('PORTAL_HTML_SUPPLEMENT', $portal['source_kind']);
        $this->assertSame('Portal HTML (bukan API resmi)', $portal['source_label']);
        $this->assertSame(3, $portal['record_count']);

        $months = $portal['indicators']['1.03.0013']['months'];
        $this->assertEqualsWithDelta(445.9, $months[1]['nilai'], 0.0001);
        $this->assertTrue($months[7]['is_zero']);
        $this->assertFalse($months[7]['is_missing']);
        $this->assertTrue($months[11]['is_missing']);
        $this->assertNull($months[11]['nilai']);

        // Data resmi & IDW tidak berubah.
        $this->assertSame(json_encode($baseline['analytics']['annual']), json_encode($payload['analytics']['annual']));
        $this->assertSame($baseline['geospatial']['layers']['rainfall']['period'], $payload['geospatial']['layers']['rainfall']['period']);
        $this->assertSame('2025', $payload['geospatial']['layers']['rainfall']['period']);
    }

    public function test_latest_portal_fetch_is_selected_and_failed_calibration_ignored(): void
    {
        $this->makeFetch('1.03.0013', str_repeat('a', 64), '2026-12-11 08:00:00')
            ->values()->create([
                'id_data' => '1.03.0013', 'data_id_detail' => '1.03.0013.001', 'tahun' => 2026, 'bulan' => 1,
                'nilai' => 100, 'is_missing' => false, 'is_zero' => false, 'period_type' => 'BULANAN',
            ]);
        $this->makeFetch('1.03.0013', str_repeat('b', 64), '2026-12-11 09:00:00')
            ->values()->create([
                'id_data' => '1.03.0013', 'data_id_detail' => '1.03.0013.001', 'tahun' => 2026, 'bulan' => 1,
                'nilai' => 445.9, 'is_missing' => false, 'is_zero' => false, 'period_type' => 'BULANAN',
            ]);
        // Fetch lebih baru tetapi kalibrasi gagal: tidak boleh dipakai.
        $this->makeFetch('1.03.0013', str_repeat('d', 64), '2026-12-11 10:00:00', 'FAIL')
            ->values()->create([
                'id_data' => '1.03.0013', 'data_id_detail' => '1.03.0013.001', 'tahun' => 2026, 'bulan' => 1,
                'nilai' => 999, 'is_missing' => false, 'is_zero' => false, 'period_type' => 'BULANAN',
            ]);
        config(['bantul.portal_rainfall_enabled' => true]);

        $payload = $this->getJson('/api/dashboard')->json();
        $this->assertEqualsWithDelta(445.9, $payload['sources']['portalRainfall']['indicators']['1.03.0013']['months'][1]['nilai'], 0.0001);
    }

    public function test_portal_table_unavailable_is_graceful(): void
    {
        config([
            'database.connections.portal_probe' => array_merge(config('database.connections.sqlite'), ['database' => ':memory:']),
            'bantul.portal_rainfall_enabled' => true,
        ]);
        DB::purge('portal_probe');
        $this->app->instance(PortalRainfallDataService::class, new PortalRainfallDataService('portal_probe'));

        $payload = $this->getJson('/api/dashboard')->assertStatus(200)->json();

        $this->assertSame('TABLE_UNAVAILABLE', $payload['sources']['portalRainfall']['status']);
        $this->assertSame([], $payload['sources']['portalRainfall']['years']);
    }

    public function test_metadata_entry_describes_portal_origin(): void
    {
        $this->seedPortalData();
        config(['bantul.portal_rainfall_enabled' => true]);

        $payload = $this->getJson('/api/dashboard')->json();
        $entry = collect($payload['meta']['dataSources'])->firstWhere('source_name', 'Satu Data Bantul - Portal HTML');

        $this->assertNotNull($entry);
        $this->assertSame('portal_html', $entry['source_type']);
        $this->assertSame('PARTIAL', $entry['status']);
        $this->assertSame('2026', $entry['stored_period']);
        $this->assertSame('PARTIAL', $entry['year_status']['2026'] ?? null);
        $this->assertSame(3, $entry['record_count']);
    }
}
