<?php

namespace Tests\Feature;

use App\Services\AppCycleSyncService;
use App\Services\RainfallDataService;
use App\Services\RainfallInterpolationService;
use App\Services\SyncAlertService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Test suite untuk SyncSatuDataRainfallCommand.
 *
 * Skenario yang diuji:
 *  1. Sinkronisasi sukses 100% — semua 22 endpoint merespons valid
 *  2. Semua endpoint gagal — snapshot lokal TIDAK boleh terhapus
 *  3. Kegagalan sebagian (partial) — snapshot lama yang ada dipertahankan
 *  4. --dry-run — tidak ada file yang ditulis, exit code mencerminkan ketersediaan
 *  5. --dry-run dengan semua endpoint tidak terjangkau — exit code 1
 *  6. Log kegagalan ditulis ke channel satu_data_sync
 *  7. Alert dikirim saat ada kegagalan (mocking SyncAlertService)
 *  8. --no-alert menonaktifkan pengiriman alert
 *  9. Exit code CI/CD: 0 jika ≥1 berhasil, 1 jika semua gagal
 * 10. Koneksi timeout tidak menghapus snapshot yang ada
 */
class SyncSatuDataRainfallCommandTest extends TestCase
{
    protected string $tempDir;

    /** Payload Satu Data Bantul yang valid untuk satu indikator. */
    protected array $validPayload;

    protected string $syncStatusPath;
    protected ?string $backupSyncStatus = null;
    protected string $tempStateFile;
    protected string $syncStatePath;
    protected ?string $backupSyncState = null;
    protected string $tempGeoDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->syncStatusPath = storage_path('app/rainfall_sync_status.json');
        $this->backupSyncStatus = is_file($this->syncStatusPath)
            ? (string) file_get_contents($this->syncStatusPath)
            : null;

        // Isolasi state siklus: command tidak boleh menulis state produksi.
        $this->syncStatePath = storage_path('app/sync_cycle_state.json');
        $this->backupSyncState = is_file($this->syncStatePath)
            ? (string) file_get_contents($this->syncStatePath)
            : null;
        $this->tempStateFile = sys_get_temp_dir().'/bantul_command_state_'.uniqid().'.json';
        $cycle = new AppCycleSyncService($this->tempStateFile);
        $this->app->singleton(AppCycleSyncService::class, fn () => $cycle);

        // Isolasi keluaran interpolasi dari storage runtime.
        $this->tempGeoDir = sys_get_temp_dir().'/bantul_command_geo_'.uniqid();
        @mkdir($this->tempGeoDir, 0755, true);
        $this->app->singleton(RainfallInterpolationService::class, fn ($app) => new RainfallInterpolationService(
            $app->make(RainfallDataService::class),
            $app->make(\App\Services\RainfallStationService::class),
            $app->make(\App\Services\VulnerableSettlementService::class),
            $this->tempGeoDir
        ));

        $this->tempDir = storage_path('app/temp_command_test_json_'.uniqid('', true));
        if (! is_dir($this->tempDir)) {
            mkdir($this->tempDir, 0755, true);
        }
        config(['bantul.rainfall_json_dir' => $this->tempDir]);

        $this->validPayload = [
            'status'  => 'success',
            'message' => 'Data detail retrieved successfully',
            'data'    => [
                'count'  => 1,
                'result' => [
                    [
                        'id_data'   => '1.03.0008',
                        'nama_data' => 'Jumlah curah hujan di stasiun pemantau Ringinharjo menurut bulan',
                        'data_type' => 'indikator',
                        'data_unit' => 'Mm',
                        'value'     => [
                            ['year' => '2021', 'value' => '1.537,00', 'status' => 'tetap'],
                            ['year' => '2022', 'value' => '2.878,00', 'status' => 'tetap'],
                            ['year' => '2023', 'value' => '936,50',   'status' => 'tetap'],
                            ['year' => '2024', 'value' => '3.196,20', 'status' => 'tetap'],
                            ['year' => '2025', 'value' => '2.032,20', 'status' => 'tetap'],
                        ],
                    ],
                ],
            ],
        ];
    }

    protected function tearDown(): void
    {
        app(RainfallDataService::class)->clearCache();

        // Hapus direktori test — rekursif
        if (is_dir($this->tempDir)) {
            foreach (glob($this->tempDir.'/*.json') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($this->tempDir);
        }

        // Pulihkan status sinkronisasi produksi yang ditulis oleh command selama test.
        if ($this->backupSyncStatus !== null) {
            file_put_contents($this->syncStatusPath, $this->backupSyncStatus, LOCK_EX);
        } elseif (is_file($this->syncStatusPath)) {
            @unlink($this->syncStatusPath);
        }

        @unlink($this->tempStateFile);
        if ($this->backupSyncState !== null) {
            file_put_contents($this->syncStatePath, $this->backupSyncState, LOCK_EX);
        }

        foreach (glob($this->tempGeoDir.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->tempGeoDir);

        parent::tearDown();
    }

    // ─────────────────────────────────────────────────────────────────────────
    // SKENARIO 1: Sinkronisasi sukses 100%
    // ─────────────────────────────────────────────────────────────────────────

    public function test_sync_rainfall_sukses_100_persen_semua_endpoint_merespons_valid(): void
    {
        Http::fake([
            'https://data.bantulkab.go.id/api/indikator/*' => Http::response($this->validPayload, 200),
        ]);

        $this->artisan('bantul:sync-rainfall --delay=0 --timeout=5')
            ->expectsOutputToContain('Bantul Flood Intelligence — Sinkronisasi Curah Hujan Historis')
            ->expectsOutputToContain('Berhasil disinkronkan: 22')
            ->expectsOutputToContain('Sinkronisasi tuntas 100%')
            ->assertExitCode(0);

        // Status file harus terbentuk dengan status SUCCESS
        $this->assertFileExists(storage_path('app/rainfall_sync_status.json'));
        $status = json_decode((string) file_get_contents(storage_path('app/rainfall_sync_status.json')), true);
        $this->assertSame('SUCCESS', $status['status']);
        $this->assertSame(22, $status['total_indicators']);
        $this->assertSame(22, $status['synced_count']);
        $this->assertSame(0,  $status['failed_count']);
    }

    public function test_command_memakai_state_siklus_terisolasi_dan_tidak_menulis_state_produksi(): void
    {
        $prodPath = storage_path('app/sync_cycle_state.json');
        $before = is_file($prodPath) ? (string) file_get_contents($prodPath) : null;

        Http::fake([
            'https://data.bantulkab.go.id/api/indikator/*' => Http::response($this->validPayload, 200),
        ]);

        $this->artisan('bantul:sync-rainfall --delay=0 --timeout=5 --no-interpolate')->assertExitCode(0);

        $after = is_file($prodPath) ? (string) file_get_contents($prodPath) : null;
        $this->assertSame($before, $after, 'State siklus produksi tidak boleh berubah.');
        $this->assertFileExists($this->tempStateFile, 'State siklus terisolasi harus dipakai.');

        $state = json_decode((string) file_get_contents($this->tempStateFile), true);
        $this->assertSame('SUCCESS', $state['status']);
        $this->assertSame(22, \App\Models\ApiSyncLog::where('cycle_id', $state['cycle_id'])->count());
        $cycle = \App\Models\SyncCycle::find($state['cycle_id']);
        $this->assertNotNull($cycle);
        $this->assertSame('SUCCESS', $cycle->status);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // SKENARIO 2: Semua endpoint gagal — snapshot TIDAK boleh terhapus
    // ─────────────────────────────────────────────────────────────────────────

    public function test_snapshot_lokal_tidak_terhapus_ketika_semua_endpoint_gagal(): void
    {
        // Buat snapshot lokal yang sudah ada sebelumnya
        $snapshotFile  = $this->tempDir.'/1_03_0008.json';
        $snapshotData  = json_encode(['status' => 'success', 'data' => ['result' => [['id_data' => '1.03.0008', 'value' => []]]]]);
        file_put_contents($snapshotFile, $snapshotData);

        $this->assertFileExists($snapshotFile, 'Prasyarat: snapshot lokal harus ada sebelum test dijalankan');

        // Seluruh endpoint merespons HTTP 503
        Http::fake([
            'https://data.bantulkab.go.id/api/indikator/*' => Http::response(['error' => 'Service Unavailable'], 503),
        ]);

        $this->artisan('bantul:sync-rainfall --delay=0 --timeout=2 --no-alert')
            ->expectsOutputToContain('snapshot sebelumnya tetap dipertahankan')
            ->expectsOutputToContain('storage/logs/satu_data_sync.log')
            ->assertExitCode(1); // Semua gagal = exit 1

        // KRITIS: snapshot lama HARUS tetap ada
        $this->assertFileExists(
            $snapshotFile,
            'Snapshot lokal harus DIPERTAHANKAN meski seluruh endpoint gagal'
        );

        // Konten snapshot harus identik (tidak dimodifikasi)
        $this->assertSame(
            $snapshotData,
            file_get_contents($snapshotFile),
            'Konten snapshot tidak boleh berubah'
        );
    }

    // ─────────────────────────────────────────────────────────────────────────
    // SKENARIO 3: Kegagalan parsial — snapshot lama dipertahankan
    // ─────────────────────────────────────────────────────────────────────────

    public function test_sinkronisasi_partial_mempertahankan_snapshot_lama_pada_endpoint_gagal(): void
    {
        // Buat snapshot untuk endpoint yang akan gagal
        $existingSnapshot     = $this->tempDir.'/9_29_0002.json';
        $existingSnapshotData = json_encode(['status' => 'success', 'data' => ['result' => []]]);
        file_put_contents($existingSnapshot, $existingSnapshotData);

        Http::fake([
            // Stasiun Pemantau (13 endpoint) — semua berhasil
            'https://data.bantulkab.go.id/api/indikator/1.*' => Http::response($this->validPayload, 200),
            // Pos Hujan BPP (9 endpoint) — semua gagal
            'https://data.bantulkab.go.id/api/indikator/9.*' => Http::response(['status' => 'error'], 500),
        ]);

        $this->artisan('bantul:sync-rainfall --delay=0 --timeout=2 --no-alert')
            ->expectsOutputToContain('Perhatian: Terdapat')
            ->assertExitCode(0); // Ada yang berhasil = exit 0

        // Snapshot dari endpoint gagal harus masih ada
        $this->assertFileExists(
            $existingSnapshot,
            'Snapshot endpoint gagal harus dipertahankan'
        );
        $this->assertSame($existingSnapshotData, file_get_contents($existingSnapshot));

        // Status file harus PARTIAL
        $status = json_decode((string) file_get_contents(storage_path('app/rainfall_sync_status.json')), true);
        $this->assertSame('PARTIAL', $status['status']);
        $this->assertGreaterThan(0, $status['synced_count']);
        $this->assertGreaterThan(0, $status['failed_count']);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // SKENARIO 4: --dry-run — tidak ada file ditulis, endpoint tersedia
    // ─────────────────────────────────────────────────────────────────────────

    public function test_dry_run_tidak_menyimpan_file_ketika_semua_endpoint_tersedia(): void
    {
        Http::fake([
            'https://data.bantulkab.go.id/api/indikator/*' => Http::response($this->validPayload, 200),
        ]);

        $filesBefore = glob($this->tempDir.'/*.json') ?: [];

        $this->artisan('bantul:sync-rainfall --dry-run --delay=0 --timeout=5')
            ->expectsOutputToContain('DRY-RUN — Tidak ada data yang disimpan ke storage')
            ->expectsOutputToContain('Memeriksa 22 endpoint')
            ->expectsOutputToContain('22/22 endpoint tersedia')
            ->assertExitCode(0);

        // KRITIS: tidak boleh ada file JSON baru ditulis
        $filesAfter = glob($this->tempDir.'/*.json') ?: [];
        $this->assertSame(
            count($filesBefore),
            count($filesAfter),
            'Dry-run tidak boleh membuat file JSON baru di storage'
        );

        // rainfall_sync_status.json tidak boleh dibuat oleh dry-run
        // (hanya dibuat oleh sinkronisasi penuh)
    }

    // ─────────────────────────────────────────────────────────────────────────
    // SKENARIO 5: --dry-run dengan endpoint tidak terjangkau → exit code 1
    // ─────────────────────────────────────────────────────────────────────────

    public function test_dry_run_mengembalikan_exit_code_1_ketika_ada_endpoint_tidak_terjangkau(): void
    {
        Http::fake([
            // Sebagian endpoint tidak terjangkau
            'https://data.bantulkab.go.id/api/indikator/1.*' => Http::response($this->validPayload, 200),
            'https://data.bantulkab.go.id/api/indikator/9.*' => Http::response([], 503),
        ]);

        $this->artisan('bantul:sync-rainfall --dry-run --delay=0 --timeout=2')
            ->expectsOutputToContain('DRY-RUN')
            ->assertExitCode(1); // Ada endpoint tidak terjangkau = exit 1

        // Tetap tidak ada file yang ditulis
        $files = glob($this->tempDir.'/*.json') ?: [];
        $this->assertCount(0, $files, 'Dry-run tidak boleh menulis file meskipun ada endpoint gagal');
    }

    // ─────────────────────────────────────────────────────────────────────────
    // SKENARIO 6: Log kegagalan ditulis ke channel satu_data_sync
    // ─────────────────────────────────────────────────────────────────────────

    public function test_log_kegagalan_ditulis_ke_channel_satu_data_sync(): void
    {
        Http::fake([
            'https://data.bantulkab.go.id/api/indikator/*' => Http::response(['status' => 'error'], 500),
        ]);

        Log::shouldReceive('channel')
            ->with('satu_data_sync')
            ->atLeast()->once()
            ->andReturnSelf();

        Log::shouldReceive('error')
            ->atLeast()->once()
            ->withArgs(function (string $message, array $context) {
                return str_contains($message, 'PARTIAL/FAILED')
                    || str_contains($message, 'failed_count');
            });

        Log::shouldReceive('warning')->zeroOrMoreTimes()->andReturnNull();
        Log::shouldReceive('info')->zeroOrMoreTimes()->andReturnNull();

        $this->artisan('bantul:sync-rainfall --delay=0 --timeout=2 --no-alert')
            ->assertExitCode(1);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // SKENARIO 7: Alert dikirim ketika ada kegagalan
    // ─────────────────────────────────────────────────────────────────────────

    public function test_alert_dikirim_ketika_ada_endpoint_gagal(): void
    {
        Http::fake([
            'https://data.bantulkab.go.id/api/indikator/*' => Http::response(['status' => 'error'], 500),
        ]);

        // Mock SyncAlertService
        $mockAlert = $this->mock(SyncAlertService::class);
        $mockAlert->shouldReceive('sendFailureAlert')
            ->once()
            ->withArgs(function (array $report) {
                return $report['failed_count'] > 0
                    && isset($report['details'])
                    && is_array($report['details']);
            });

        $this->artisan('bantul:sync-rainfall --delay=0 --timeout=2')
            ->assertExitCode(1);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // SKENARIO 8: --no-alert menonaktifkan pengiriman alert
    // ─────────────────────────────────────────────────────────────────────────

    public function test_no_alert_flag_mencegah_pengiriman_alert(): void
    {
        Http::fake([
            'https://data.bantulkab.go.id/api/indikator/*' => Http::response(['status' => 'error'], 500),
        ]);

        $mockAlert = $this->mock(SyncAlertService::class);
        $mockAlert->shouldNotReceive('sendFailureAlert');

        $this->artisan('bantul:sync-rainfall --delay=0 --timeout=2 --no-alert')
            ->expectsOutputToContain('Alert dinonaktifkan via --no-alert')
            ->assertExitCode(1);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // SKENARIO 9: Exit code CI/CD — 0 jika ≥1 berhasil
    // ─────────────────────────────────────────────────────────────────────────

    public function test_exit_code_0_ketika_minimal_satu_endpoint_berhasil(): void
    {
        Http::fake([
            // Hanya endpoint pertama yang berhasil
            'https://data.bantulkab.go.id/api/indikator/1.03.0008*' => Http::response($this->validPayload, 200),
            'https://data.bantulkab.go.id/api/indikator/*'           => Http::response([], 503),
        ]);

        $this->artisan('bantul:sync-rainfall --delay=0 --timeout=2 --no-alert')
            ->assertExitCode(0); // Minimal 1 berhasil → exit 0
    }

    public function test_exit_code_1_ketika_semua_endpoint_gagal(): void
    {
        Http::fake([
            'https://data.bantulkab.go.id/api/indikator/*' => Http::response([], 503),
        ]);

        $this->artisan('bantul:sync-rainfall --delay=0 --timeout=2 --no-alert')
            ->assertExitCode(1); // Semua gagal → exit 1
    }

    // ─────────────────────────────────────────────────────────────────────────
    // SKENARIO 10: Timeout koneksi tidak menghapus snapshot yang ada
    // ─────────────────────────────────────────────────────────────────────────

    public function test_timeout_koneksi_tidak_menghapus_snapshot_yang_ada(): void
    {
        // Buat snapshots untuk semua 22 endpoint
        $indicators = config('bantul.rainfall_indicators', []);
        $createdFiles = [];
        foreach ($indicators as $conf) {
            foreach ($conf['id_data'] ?? [] as $idData) {
                $filename = str_replace('.', '_', $idData).'.json';
                $path     = $this->tempDir.DIRECTORY_SEPARATOR.$filename;
                file_put_contents($path, json_encode(['status' => 'success', 'data' => ['result' => []]]));
                $createdFiles[] = $path;
            }
        }

        $this->assertCount(22, $createdFiles, 'Harus ada 22 file snapshot yang dibuat untuk prasyarat test');

        // Simulasi timeout/koneksi terputus
        Http::fake(function () {
            throw new \Illuminate\Http\Client\ConnectionException('Connection timed out');
        });

        $this->artisan('bantul:sync-rainfall --delay=0 --timeout=1 --no-alert')
            ->assertExitCode(1);

        // KRITIS: semua 22 snapshot harus tetap ada
        foreach ($createdFiles as $file) {
            $this->assertFileExists($file, "Snapshot {$file} harus tetap ada setelah timeout");
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // SKENARIO BONUS: buildAlertMessage menghasilkan teks yang benar
    // ─────────────────────────────────────────────────────────────────────────

    public function test_sync_alert_service_build_alert_message_berisi_informasi_lengkap(): void
    {
        $report = [
            'timestamp'        => '2026-10-21T10:00:00+07:00',
            'status'           => 'PARTIAL',
            'total_indicators' => 22,
            'synced_count'     => 13,
            'failed_count'     => 9,
            'duration_sec'     => 14.7,
            'details'          => [
                ['id_data' => '9.29.0002', 'kelompok' => 'Pos Hujan BPP', 'status' => 'FAILED_FALLBACK_RETAINED', 'http_status' => 503, 'message' => 'Respons HTTP 503'],
                ['id_data' => '9.29.0003', 'kelompok' => 'Pos Hujan BPP', 'status' => 'SUCCESS',                 'http_status' => 200, 'message' => 'OK'],
            ],
        ];

        $alertService = new SyncAlertService;
        $message      = $alertService->buildAlertMessage($report);

        $this->assertStringContainsString('Bantul Flood Intelligence',   $message);
        $this->assertStringContainsString('PARTIAL',                     $message);
        $this->assertStringContainsString('13 / 22',                     $message);
        $this->assertStringContainsString('9 / 22',                      $message);
        $this->assertStringContainsString('9.29.0002',                   $message);
        $this->assertStringContainsString('HTTP 503',                    $message);
        $this->assertStringContainsString('snapshot lokal dipertahankan', $message);
    }
}
