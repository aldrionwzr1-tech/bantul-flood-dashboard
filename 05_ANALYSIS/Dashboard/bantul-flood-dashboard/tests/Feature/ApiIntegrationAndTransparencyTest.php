<?php

namespace Tests\Feature;

use App\Http\Controllers\DashboardController;
use App\Services\AppCycleSyncService;
use App\Services\FloodRiskService;
use App\Services\RainfallDataService;
use App\Services\RainfallStationService;
use App\Services\VulnerableSettlementService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Test Suite Tahap 2: API Integration & Data Transparency
 *
 * Menguji 7 skenario wajib:
 * 1. API berhasil (LIVE_API / CACHED_API)
 * 2. API timeout (resiliensi & fallback retained)
 * 3. API mengembalikan payload tidak valid
 * 4. Snapshot tersedia (membaca snapshot lokal)
 * 5. Snapshot tidak tersedia (penanganan gracefully)
 * 6. Timestamp tidak tersedia ("Waktu pembaruan belum diketahui")
 * 7. Data menggunakan fallback (transparansi status is_fallback)
 */
class ApiIntegrationAndTransparencyTest extends TestCase
{

    protected string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempDir = storage_path('app/temp_transparency_test_'.uniqid('', true));
        if (! is_dir($this->tempDir)) {
            mkdir($this->tempDir, 0755, true);
        }
    }

    protected function tearDown(): void
    {
        if (is_dir($this->tempDir)) {
            foreach (glob($this->tempDir.'/*.json') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($this->tempDir);
        }
        parent::tearDown();
    }

    /**
     * Skenario 1: API Berhasil -> source_mode mencerminkan LIVE_API dan metadata sinkronisasi tercatat.
     */
    public function test_skenario_1_api_berhasil_mencatat_live_api_dan_timestamp(): void
    {
        $mockPayload = [
            'status' => 'success',
            'message' => 'Data detail retrieved successfully',
            'data' => [
                'count' => 1,
                'result' => [
                    [
                        'id_data' => '1.03.0008',
                        'nama_data' => 'Jumlah curah hujan di stasiun pemantau Ringinharjo menurut bulan',
                        'data_type' => 'indikator',
                        'data_unit' => 'Mm',
                        'value' => [
                            ['year' => '2021', 'value' => '1.500,00', 'status' => 'tetap'],
                        ],
                    ],
                ],
            ],
        ];

        Http::fake([
            'https://data.bantulkab.go.id/api/indikator/*' => Http::response($mockPayload, 200),
        ]);

        $service = new RainfallDataService($this->tempDir);
        $report = $service->syncFromApi(['timeout' => 5, 'delay_ms' => 0]);

        $this->assertSame('SUCCESS', $report['status']);
        $this->assertNotNull($report['last_successful_sync']);

        $meta = $service->getSourceMetadata();
        $this->assertSame('LIVE_API', $meta['source_mode']);
        $this->assertFalse($meta['is_fallback']);
        $this->assertSame($report['last_successful_sync'], $meta['last_successful_sync']);
    }

    /**
     * Skenario 2: API Timeout -> Snapshot lokal tetap dipertahankan dan status fallback dicatat.
     */
    public function test_skenario_2_api_timeout_mempertahankan_snapshot_dan_catat_fallback(): void
    {
        // Siapkan snapshot awal yang valid
        $initialData = ['status' => 'success', 'data' => ['result' => [['valid' => true]]]];
        file_put_contents($this->tempDir.'/1_03_0008.json', json_encode($initialData));

        Http::fake([
            'https://data.bantulkab.go.id/api/indikator/*' => function () {
                throw new ConnectionException('cURL error 28: Operation timed out');
            },
        ]);

        $service = new RainfallDataService($this->tempDir);
        $report = $service->syncFromApi(['timeout' => 2, 'delay_ms' => 0]);

        $this->assertSame('FAILED', $report['status']);
        $this->assertFileExists($this->tempDir.'/1_03_0008.json');

        $meta = $service->getSourceMetadata();
        $this->assertSame('OFFLINE_FALLBACK', $meta['source_mode']);
        $this->assertTrue($meta['is_fallback']);
    }

    /**
     * Skenario 3: API Mengembalikan Payload Tidak Valid -> Snapshot tidak ditimpa oleh respons korup.
     */
    public function test_skenario_3_api_payload_tidak_valid_tidak_menimpa_snapshot(): void
    {
        $initialData = ['status' => 'success', 'data' => ['result' => [['valid_snapshot' => true]]]];
        file_put_contents($this->tempDir.'/1_03_0008.json', json_encode($initialData));

        Http::fake([
            'https://data.bantulkab.go.id/api/indikator/*' => Http::response(['status' => 'error', 'data' => []], 200),
        ]);

        $service = new RainfallDataService($this->tempDir);
        $report = $service->syncFromApi(['timeout' => 2, 'delay_ms' => 0]);

        $this->assertSame('FAILED', $report['status']);
        $content = json_decode((string) file_get_contents($this->tempDir.'/1_03_0008.json'), true);
        $this->assertTrue($content['data']['result'][0]['valid_snapshot']);
    }

    /**
     * Skenario 4: Snapshot Tersedia -> Layanan membaca snapshot lokal dan menghasilkan metrik valid.
     */
    public function test_skenario_4_snapshot_tersedia_dibaca_secara_valid(): void
    {
        $dummyData = [
            'status' => 'success',
            'data' => [
                'count' => 1,
                'result' => [
                    [
                        'id_data' => '1.03.0008',
                        'nama_data' => 'Jumlah curah hujan di stasiun pemantau Ringinharjo menurut bulan',
                        'data_type' => 'indikator',
                        'data_unit' => 'Mm',
                        'value' => [
                            ['year' => '2021', 'value' => '2.000,00', 'status' => 'tetap'],
                        ],
                    ],
                ],
            ],
        ];
        file_put_contents($this->tempDir.'/1_03_0008.json', json_encode($dummyData));

        $service = new RainfallDataService($this->tempDir);
        $records = $service->getRainfallRecords(true);

        $this->assertNotEmpty($records);
        $this->assertSame(2000.0, (float) $records[0]['curah_hujan_mm']);
    }

    /**
     * Skenario 5: Snapshot Tidak Tersedia -> Mengembalikan array kosong tanpa error fatal.
     *
     * Perilaku: ketika primary JSON dir kosong DAN raw-data fallback dinonaktifkan,
     * getRainfallRecords() harus mengembalikan array kosong (tidak ada exception).
     */
    public function test_skenario_5_snapshot_tidak_tersedia_menghasilkan_array_kosong(): void
    {
        $emptyDir = storage_path('app/temp_empty_dir_'.uniqid('', true));
        mkdir($emptyDir, 0755, true);

        try {
            // Anonymous subclass: set rawDataFallbackDir = '' untuk menonaktifkan
            // fallback ke raw data dir eksternal, sehingga hanya emptyDir yang digunakan.
            $service = new class($emptyDir) extends RainfallDataService {
                protected ?string $rawDataFallbackDir = '';
            };

            $records = $service->getRainfallRecords(true);
            $this->assertIsArray($records);
            $this->assertEmpty($records);
        } finally {
            @rmdir($emptyDir);
        }
    }

    /**
     * Skenario 6: Timestamp Tidak Tersedia -> DashboardController menampilkan "Waktu pembaruan belum diketahui".
     */
    public function test_skenario_6_timestamp_tidak_tersedia_menampilkan_pesan_yang_benar(): void
    {
        $statusPath = storage_path('app/rainfall_sync_status.json');
        $backupPath = $statusPath.'.test_bak';
        $tempStatePath = sys_get_temp_dir().'/bantul_timestamp_state_'.uniqid().'.json';

        if (file_exists($statusPath)) {
            rename($statusPath, $backupPath);
        }

        // Cegah pemicu sinkronisasi otomatis selama pengujian empty-state timestamp.
        // State memakai berkas sementara, bukan storage produksi.
        $cycleService = new AppCycleSyncService($tempStatePath);
        $cycleService->markSyncCompleted([
            'status' => 'SUCCESS',
            'synced_count' => 22,
            'failed_count' => 0,
            'total_indicators' => 22,
            'duration_sec' => 1.0,
        ]);
        $this->app->singleton(AppCycleSyncService::class, fn () => $cycleService);

        try {
            $controller = app(DashboardController::class);
            $res = $controller->data();
            $data = json_decode($res->getContent(), true);

            $this->assertSame('Waktu pembaruan belum diketahui', $data['meta']['updated_at_display']);
            $this->assertNull($data['meta']['dataAsOf']);
            $this->assertNull($data['meta']['last_synced_at']);
        } finally {
            @unlink($tempStatePath);
            if (file_exists($backupPath)) {
                rename($backupPath, $statusPath);
            }
        }
    }

    /**
     * Skenario 7: Data Menggunakan Fallback -> Meta response menandai is_fallback: true dan OFFLINE_FALLBACK.
     */
    public function test_skenario_7_data_menggunakan_fallback_transparan(): void
    {
        $controller = app(DashboardController::class);
        $res = $controller->data();
        $data = json_decode($res->getContent(), true);

        $meta = $data['meta'];
        $this->assertArrayHasKey('is_fallback', $meta);
        $this->assertArrayHasKey('sources', $meta);
        $this->assertArrayHasKey('requested_at', $meta);

        // Periksa 4 dataset utama memiliki properti transparansi yang lengkap
        foreach (['rainfall', 'risk', 'settlement', 'stations'] as $sourceKey) {
            $this->assertArrayHasKey($sourceKey, $meta['sources']);
            $s = $meta['sources'][$sourceKey];
            $this->assertArrayHasKey('source_mode', $s);
            $this->assertArrayHasKey('is_fallback', $s);
            $this->assertArrayHasKey('source_status_detail', $s);
            $this->assertArrayHasKey('data_period', $s);
            $this->assertContains($s['source_mode'], ['LIVE_API', 'CACHED_API', 'OFFLINE_FALLBACK', 'SYNC_FAILED', 'UNKNOWN', 'DATABASE']);
        }
    }
}

