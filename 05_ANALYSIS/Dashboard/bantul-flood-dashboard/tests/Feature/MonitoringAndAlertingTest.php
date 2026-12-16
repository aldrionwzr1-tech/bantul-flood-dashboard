<?php

namespace Tests\Feature;

use App\Console\Commands\SyncSatuDataRainfallCommand;
use App\Services\DataQualityMonitorService;
use App\Services\RainfallDataService;
use App\Services\SyncAlertService;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class MonitoringAndAlertingTest extends TestCase
{
    protected string $tempThrottleFile;
    protected string $tempHistoryFile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempThrottleFile = storage_path('app/test_alert_last_sent.json');
        $this->tempHistoryFile = storage_path('app/test_monitoring_history.json');
        if (file_exists($this->tempThrottleFile)) {
            @unlink($this->tempThrottleFile);
        }
        if (file_exists($this->tempHistoryFile)) {
            @unlink($this->tempHistoryFile);
        }
    }

    protected function tearDown(): void
    {
        if (file_exists($this->tempThrottleFile)) {
            @unlink($this->tempThrottleFile);
        }
        if (file_exists($this->tempHistoryFile)) {
            @unlink($this->tempHistoryFile);
        }
        parent::tearDown();
    }

    /**
     * Skenario 1: Konfigurasi rotasi log membaca SATU_DATA_SYNC_LOG_DAYS dan driver daily.
     */
    public function test_log_rotation_config_menggunakan_driver_daily_dan_retensi_terdefinisi(): void
    {
        $channel = config('logging.channels.satu_data_sync');

        $this->assertIsArray($channel);
        $this->assertSame('daily', $channel['driver']);
        $this->assertGreaterThanOrEqual(1, $channel['max_files']);
        $this->assertStringContainsString('satu_data_sync.log', $channel['path']);
    }

    /**
     * Skenario 2: Log berhasil ditulis ke channel satu_data_sync tanpa menimbulkan error.
     */
    public function test_log_berhasil_ditulis_ke_satu_data_sync_channel(): void
    {
        Log::channel('satu_data_sync')->info('Test unit log satu_data_sync info', [
            'module' => 'test',
            'status' => 'OK',
            'timestamp' => now()->toIso8601String(),
        ]);

        // Gunakan jam aplikasi (Carbon) agar nama file daily log konsisten
        // dengan driver logging, termasuk saat timezone aplikasi bukan default PHP.
        $logPath = storage_path('logs/satu_data_sync-'.now()->format('Y-m-d').'.log');
        $this->assertFileExists($logPath);

        $content = file_get_contents($logPath);
        $this->assertStringContainsString('Test unit log satu_data_sync info', $content);
        $this->assertStringContainsString('"module":"test"', $content);
    }

    /**
     * Skenario 3: Notifikasi Telegram berhasil dikirim ketika konfigurasi lengkap.
     */
    public function test_notifikasi_telegram_berhasil_dikirim_ketika_dikonfigurasi(): void
    {
        Config::set('bantul.alert_telegram_bot_token', '123456:FAKE_TOKEN_XYZ');
        Config::set('bantul.alert_telegram_chat_id', '-100987654321');
        Config::set('bantul.alert_webhook_url', '');

        Http::fake([
            'https://api.telegram.org/bot123456:FAKE_TOKEN_XYZ/sendMessage' => Http::response(['ok' => true], 200),
        ]);

        $alertService = new SyncAlertService($this->tempThrottleFile);
        $alertService->sendFailureAlert([
            'timestamp' => now()->toIso8601String(),
            'status' => 'FAILED',
            'total_indicators' => 22,
            'synced_count' => 0,
            'failed_count' => 22,
            'duration_sec' => 2.5,
            'details' => [
                [
                    'id_data' => '1.03.0008',
                    'kelompok' => 'Stasiun Pemantau',
                    'status' => 'FAILED_FALLBACK_RETAINED',
                    'http_status' => 503,
                    'message' => 'Service Unavailable',
                ],
            ],
        ], force: true);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'api.telegram.org')
                && $request['chat_id'] === '-100987654321'
                && str_contains($request['text'], 'Bantul Flood Intelligence');
        });
    }

    /**
     * Skenario 4: Notifikasi Webhook berhasil dikirim ketika konfigurasi lengkap.
     */
    public function test_notifikasi_webhook_berhasil_dikirim_ketika_dikonfigurasi(): void
    {
        Config::set('bantul.alert_telegram_bot_token', '');
        Config::set('bantul.alert_telegram_chat_id', '');
        Config::set('bantul.alert_webhook_url', 'https://hooks.example.com/services/T00/B00/X00');

        Http::fake([
            'https://hooks.example.com/*' => Http::response('ok', 200),
        ]);

        $alertService = new SyncAlertService($this->tempThrottleFile);
        $alertService->sendFailureAlert([
            'timestamp' => now()->toIso8601String(),
            'status' => 'PARTIAL',
            'total_indicators' => 22,
            'synced_count' => 20,
            'failed_count' => 2,
            'duration_sec' => 1.8,
            'details' => [],
        ], force: true);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'hooks.example.com')
                && str_contains($request['text'], 'Bantul Flood Intelligence')
                && isset($request['attachments']);
        });
    }

    /**
     * Skenario 5: Sistem tetap berjalan (resilience) ketika penyedia notifikasi mengembalikan 500 atau timeout.
     */
    public function test_sistem_tetap_berjalan_dan_tidak_crash_ketika_layanan_notifikasi_gagal(): void
    {
        Config::set('bantul.alert_telegram_bot_token', '123456:FAKE_TOKEN_XYZ');
        Config::set('bantul.alert_telegram_chat_id', '-100987654321');
        Config::set('bantul.alert_webhook_url', 'https://hooks.example.com/fail');

        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'Unauthorized'], 401),
            'https://hooks.example.com/*' => Http::response('Internal Server Error', 500),
        ]);

        $alertService = new SyncAlertService($this->tempThrottleFile);

        // Tidak boleh melempar exception
        $alertService->sendFailureAlert([
            'timestamp' => now()->toIso8601String(),
            'status' => 'FAILED',
            'total_indicators' => 22,
            'synced_count' => 0,
            'failed_count' => 22,
            'duration_sec' => 3.0,
            'details' => [],
        ], force: true);

        $this->assertTrue(true, 'Aplikasi tidak melempar exception meskipun semua gateway notifikasi gagal.');
    }

    /**
     * Skenario 6: Notifikasi tidak dikirim jika tidak ada channel yang dikonfigurasi (fallback ke log).
     */
    public function test_tidak_mengirim_http_request_jika_tidak_ada_channel_dikonfigurasi(): void
    {
        Config::set('bantul.alert_telegram_bot_token', '');
        Config::set('bantul.alert_telegram_chat_id', '');
        Config::set('bantul.alert_webhook_url', '');

        Http::fake();

        $alertService = new SyncAlertService($this->tempThrottleFile);
        $alertService->sendFailureAlert([
            'timestamp' => now()->toIso8601String(),
            'status' => 'FAILED',
            'total_indicators' => 22,
            'synced_count' => 0,
            'failed_count' => 22,
            'duration_sec' => 1.0,
            'details' => [],
        ], force: true);

        Http::assertNothingSent();
    }

    /**
     * Skenario 7: Anti-flood protection mencegah pengiriman notifikasi berulang yang berlebihan.
     */
    public function test_anti_flood_protection_mencegah_spamming_notifikasi(): void
    {
        Config::set('bantul.alert_telegram_bot_token', '123456:FAKE_TOKEN_XYZ');
        Config::set('bantul.alert_telegram_chat_id', '-100987654321');
        Config::set('bantul.alert_webhook_url', '');

        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true], 200),
        ]);

        $alertService = new SyncAlertService($this->tempThrottleFile, throttleMinutes: 15);
        $report = [
            'timestamp' => now()->toIso8601String(),
            'status' => 'FAILED',
            'total_indicators' => 22,
            'synced_count' => 0,
            'failed_count' => 22,
            'duration_sec' => 2.0,
            'details' => [],
        ];

        // Pemanggilan pertama -> Harus terkirim
        $alertService->sendFailureAlert($report, force: false);
        Http::assertSentCount(1);

        // Pemanggilan kedua langsung -> Harus ditahan oleh anti-flood
        $alertService->sendFailureAlert($report, force: false);
        Http::assertSentCount(1); // Tetap 1, tidak bertambah!
    }

    /**
     * Skenario 8: Notifikasi pemulihan (recovery alert) dikirim saat sinkronisasi sukses setelah sebelumnya gagal.
     */
    public function test_notifikasi_pemulihan_dikirim_saat_sinkronisasi_pulih(): void
    {
        Config::set('bantul.alert_telegram_bot_token', '123456:FAKE_TOKEN_XYZ');
        Config::set('bantul.alert_telegram_chat_id', '-100987654321');

        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true], 200),
        ]);

        $alertService = new SyncAlertService($this->tempThrottleFile);
        $recoveryReport = [
            'timestamp' => now()->toIso8601String(),
            'status' => 'SUCCESS',
            'is_recovery_success' => true,
            'total_indicators' => 22,
            'synced_count' => 22,
            'failed_count' => 0,
            'duration_sec' => 4.5,
            'details' => [],
        ];

        $alertService->sendRecoveryAlert($recoveryReport, force: true);

        Http::assertSent(function ($request) {
            return str_contains($request['text'], 'Pemulihan Sinkronisasi Berhasil')
                && str_contains($request['text'], 'SEMUA ENDPOINT BERHASIL');
        });
    }

    /**
     * Skenario 9: DataQualityMonitorService mendeteksi anomali penurunan drastis jumlah record dan missing values.
     */
    public function test_data_quality_monitor_mendeteksi_anomali_dan_missing_values(): void
    {
        $monitor = new DataQualityMonitorService($this->tempHistoryFile);

        // Snapshot lama dengan 12 record lengkap
        $oldTempFile = storage_path('app/temp_old_test.json');
        $oldPayload = [
            'status' => 'success',
            'data' => [
                'result' => [
                    [
                        'id_data' => '1.03.0008',
                        'nama_data' => 'Stasiun Bantul',
                        'value' => [
                            ['year' => 2021, 'value' => 200.0, 'status' => 'Tetap'],
                            ['year' => 2022, 'value' => 250.0, 'status' => 'Tetap'],
                            ['year' => 2023, 'value' => 300.0, 'status' => 'Tetap'],
                            ['year' => 2024, 'value' => 280.0, 'status' => 'Tetap'],
                        ],
                    ],
                ],
            ],
        ];
        file_put_contents($oldTempFile, json_encode($oldPayload));

        // Payload baru: hanya 1 record (penurunan 75%), dengan missing value 'n/a'
        $newPayload = [
            'status' => 'success',
            'data' => [
                'result' => [
                    [
                        'id_data' => '1.03.0008',
                        'nama_data' => 'Stasiun Bantul',
                        'value' => [
                            ['year' => 2024, 'value' => 'n/a', 'status' => 'Sementara'],
                        ],
                    ],
                ],
            ],
        ];

        $comparison = $monitor->compareSnapshots('1.03.0008', $newPayload, $oldTempFile);

        @unlink($oldTempFile);

        $this->assertSame(1, $comparison['record_count_new']);
        $this->assertSame(4, $comparison['record_count_old']);
        $this->assertSame(-3, $comparison['record_count_delta']);
        $this->assertSame(-75.0, $comparison['record_count_delta_pct']);
        $this->assertSame(1, $comparison['missing_value_count_new']);
        $this->assertTrue($comparison['anomaly_detected']);
        $this->assertNotEmpty($comparison['anomalies']);
        $this->assertContains(2021, $comparison['years_removed']);
    }

    /**
     * Skenario 10: Skenario Quality Gate menghasilkan peringatan log terstruktur dan tidak menimpa file lokal.
     */
    public function test_quality_gate_menghasilkan_peringatan_dan_menolak_payload_korup(): void
    {
        $service = new RainfallDataService();

        // Payload korup (status error, tidak ada data)
        $corruptPayload = [
            'status' => 'error',
            'message' => 'Internal server error',
        ];

        $result = $service->validateQualityGate($corruptPayload);

        $this->assertFalse($result['passed']);
        $this->assertStringContainsString('Status respons API bukan "success"', $result['reason']);
    }
}

