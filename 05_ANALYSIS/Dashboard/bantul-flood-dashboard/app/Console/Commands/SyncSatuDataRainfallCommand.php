<?php

namespace App\Console\Commands;

use App\Services\RainfallDataService;
use App\Services\SyncAlertService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncSatuDataRainfallCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'bantul:sync-rainfall
                            {--timeout=10       : Batas waktu permintaan HTTP per indikator dalam detik}
                            {--delay=100        : Jeda antar pemanggilan endpoint dalam milidetik (mencegah rate-limiting)}
                            {--force            : Paksa sinkronisasi ulang dan invalidasi cache}
                            {--dry-run          : Cek ketersediaan 22 endpoint Satu Data tanpa menyimpan perubahan}
                            {--no-alert         : Nonaktifkan pengiriman alert/webhook meskipun ada kegagalan}
                            {--no-interpolate   : Nonaktifkan pembaruan interpolasi spasial otomatis pasca-sinkronisasi}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sinkronisasi 22 dataset curah hujan historis (2021–2025) dari REST API Satu Data Bantul (data.bantulkab.go.id)';

    /**
     * Log channel khusus untuk sinkronisasi Satu Data.
     */
    protected const SYNC_LOG_CHANNEL = 'satu_data_sync';

    /**
     * Execute the console command.
     */
    public function handle(RainfallDataService $service, SyncAlertService $alertService): int
    {
        $isDryRun = (bool) $this->option('dry-run');
        $timeout  = (int)  $this->option('timeout');
        $delayMs  = (int)  $this->option('delay');
        $force    = (bool) $this->option('force');
        $noAlert  = (bool) $this->option('no-alert');

        $this->info('================================================================');
        $this->info('  Bantul Flood Intelligence — Sinkronisasi Curah Hujan Historis');
        $this->info('  Sumber API: data.bantulkab.go.id (22 Dataset: 2021–2025)');
        if ($isDryRun) {
            $this->warn('  MODE: DRY-RUN — Tidak ada data yang disimpan ke storage.');
        }
        $this->info('================================================================');

        // ─────────────────────────────────────────────────────────────────────
        // MODE --dry-run: periksa ketersediaan endpoint tanpa menyimpan
        // ─────────────────────────────────────────────────────────────────────
        if ($isDryRun) {
            return $this->runDryRun($timeout, $delayMs);
        }

        // ─────────────────────────────────────────────────────────────────────
        // MODE NORMAL: sinkronisasi penuh dengan atomic lock bersama
        // ─────────────────────────────────────────────────────────────────────
        $cycleService = app(\App\Services\AppCycleSyncService::class);
        $lock = $cycleService->acquireLock();
        if ($lock === null) {
            $msg = 'Sinkronisasi dilewati: atomic lock (bantul_api_sync_lock) sedang digunakan oleh proses lain.';
            $this->warn($msg);
            Log::channel(self::SYNC_LOG_CHANNEL)->warning('[SyncSatuDataRainfallCommand] '.$msg);

            return self::SUCCESS;
        }

        try {
        $cycleService->updateJobStatus('RUNNING', [
            'trigger_source' => 'CLI_SCHEDULER',
            'started_at'     => now()->toIso8601String(),
            'execution_mode' => 'ARTISAN_CLI',
        ]);

        $bar    = null;
        $result = $service->syncFromApi([
            'timeout'           => $timeout,
            'delay_ms'          => $delayMs,
            'max_retries'       => RainfallDataService::DEFAULT_MAX_RETRIES,
            'max_total_seconds' => RainfallDataService::DEFAULT_MAX_SYNC_SECONDS,
            'force'             => $force,
            'cycle_id'          => $cycleService->getCycleState()['cycle_id'] ?? null,
        ], function ($current, $total, $idData, $kelompok, $status, $message) use (&$bar) {
            if ($bar === null) {
                $bar = $this->output->createProgressBar($total);
                $bar->start();
            }
            $bar->advance();
        });

        if ($bar !== null) {
            $bar->finish();
            $this->newLine(2);
        }

        // Tampilkan tabel hasil per-endpoint
        $rows = [];
        foreach ($result['details'] as $item) {
            $statusFormatted = $item['status'] === 'SUCCESS'
                ? '<info>BERHASIL</info>'
                : '<comment>SNAPSHOT_DIPERTAHANKAN</comment>';
            $rows[] = [
                $item['id_data'],
                $item['kelompok'],
                $statusFormatted,
                $item['http_status'] ?? '-',
                $item['message'],
            ];
        }
        $this->table(['ID Data', 'Kelompok', 'Status', 'HTTP', 'Keterangan'], $rows);
        $this->newLine();

        // Ringkasan
        $this->info(sprintf(
            'Ringkasan: Total %d | Berhasil disinkronkan: %d | Mempertahankan snapshot: %d | Waktu eksekusi: %.2f detik',
            $result['total_indicators'],
            $result['synced_count'],
            $result['failed_count'],
            $result['duration_sec']
        ));

        // ─────────────────────────────────────────────────────────────────────
        // PENANGANAN KEGAGALAN: log terperinci + alert
        // ─────────────────────────────────────────────────────────────────────
        if ($result['failed_count'] > 0) {
            $this->handleSyncFailures($result, $alertService, $noAlert);
        } else {
            $this->info('Sinkronisasi tuntas 100%. Cache statistik analitik curah hujan telah di-refresh.');
            Log::channel(self::SYNC_LOG_CHANNEL)->info(
                'Sinkronisasi Satu Data selesai 100%.',
                [
                    'total'       => $result['total_indicators'],
                    'synced'      => $result['synced_count'],
                    'duration'    => $result['duration_sec'],
                    'timestamp'   => $result['timestamp'],
                ]
            );

            // Jika sebelumnya mengalami kegagalan dan kini pulih sepenuhnya, kirim recovery alert
            if (($result['is_recovery_success'] ?? false) && ! $noAlert) {
                try {
                    $alertService->sendRecoveryAlert($result);
                    $this->info('  ✓ Notifikasi pemulihan (recovery alert) telah dikirim ke administrator.');
                } catch (Throwable $e) {
                    Log::channel(self::SYNC_LOG_CHANNEL)->warning('Gagal mengirim recovery alert: '.$e->getMessage());
                }
            }
        }

        // ─────────────────────────────────────────────────────────────────────
        // PEMBARUAN INTERPOLASI SPASIAL (Hanya jika sinkronisasi berhasil)
        // ─────────────────────────────────────────────────────────────────────
        if ($result['synced_count'] > 0 && ! (bool) $this->option('no-interpolate')) {
            $this->info('Memulai pembaruan interpolasi spasial curah hujan (IDW)...');
            try {
                $interpolationService = app(\App\Services\RainfallInterpolationService::class);
                $interpResult = $interpolationService->generateInterpolation();
                if ($interpResult['success']) {
                    $this->info("Interpolasi spasial berhasil diperbarui (Tahun: {$interpResult['year']}, {$interpResult['station_count']} stasiun pengamat).");
                } else {
                    $this->warn("Interpolasi spasial dilewati: {$interpResult['message']}");
                }
            } catch (Throwable $e) {
                $this->warn('Peringatan: Gagal memperbarui interpolasi spasial: '.$e->getMessage());
                Log::channel(self::SYNC_LOG_CHANNEL)->warning('Interpolasi pasca-sinkronisasi gagal: '.$e->getMessage());
            }
        }

        // ─────────────────────────────────────────────────────────────────────
        // SIKLUS SINKRONISASI: Perbarui status pada AppCycleSyncService
        // ─────────────────────────────────────────────────────────────────────
        if ($result['synced_count'] > 0) {
            $cycleService->markSyncCompleted($result);
        } else {
            $cycleService->markSyncFailed('Semua indikator API Satu Data gagal disinkronkan. Snapshot lokal dipertahankan.');
        }

        // Exit code: SUCCESS jika minimal 1 endpoint berhasil, FAILURE jika semua gagal
        return $result['synced_count'] > 0 ? self::SUCCESS : self::FAILURE;
        } catch (Throwable $e) {
            try {
                $cycleService->markSyncFailed('Pengecualian saat sinkronisasi CLI: '.$e->getMessage());
            } catch (Throwable) {
                //
            }
            Log::channel(self::SYNC_LOG_CHANNEL)->error('[SyncSatuDataRainfallCommand] Gagal: '.$e->getMessage());
            throw $e;
        } finally {
            $cycleService->releaseLock($lock);
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // PRIVATE: Penanganan kegagalan — log + alert
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Tulis log terperinci dan dispatch notifikasi ketika ada endpoint gagal.
     */
    protected function handleSyncFailures(array $result, SyncAlertService $alertService, bool $noAlert): void
    {
        $this->warn(
            "Perhatian: Terdapat {$result['failed_count']} endpoint yang tidak dapat dihubungi ".
            'atau mengembalikan respons tidak valid. Data snapshot sebelumnya tetap dipertahankan dengan aman.'
        );

        // ── Log terperinci ke satu_data_sync.log ──────────────────────────
        $failedEndpoints = array_filter(
            $result['details'],
            fn (array $d) => ($d['status'] ?? '') !== 'SUCCESS'
        );

        Log::channel(self::SYNC_LOG_CHANNEL)->error(
            "Sinkronisasi Satu Data PARTIAL/FAILED: {$result['failed_count']}/{$result['total_indicators']} endpoint gagal.",
            [
                'timestamp'       => $result['timestamp'],
                'status'          => $result['status'],
                'synced_count'    => $result['synced_count'],
                'failed_count'    => $result['failed_count'],
                'total'           => $result['total_indicators'],
                'duration_sec'    => $result['duration_sec'],
                'failed_endpoints' => array_values($failedEndpoints),
                'action'          => 'Snapshot lokal dipertahankan. Sistem tetap berfungsi dengan data cache terakhir.',
            ]
        );

        $this->line('  → Log terperinci ditulis ke: storage/logs/satu_data_sync.log');

        // ── Dispatch alert/webhook ────────────────────────────────────────
        if (! $noAlert) {
            $this->line('  → Mengirim alert notifikasi ke administrator...');
            try {
                $alertService->sendFailureAlert($result);
                $this->line('  → Alert terkirim.');
            } catch (Throwable $e) {
                $this->warn('  → Gagal mengirim alert: '.$e->getMessage());
                Log::channel(self::SYNC_LOG_CHANNEL)->warning(
                    'Gagal dispatch alert notifikasi: '.$e->getMessage()
                );
            }
        } else {
            $this->line('  → Alert dinonaktifkan via --no-alert.');
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // PRIVATE: Mode --dry-run
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Periksa ketersediaan semua 22 endpoint tanpa menyimpan apapun ke storage.
     * Hanya melakukan HEAD/GET request dan melaporkan HTTP status + latency.
     */
    protected function runDryRun(int $timeout, int $delayMs): int
    {
        $baseUrl   = (string) config('bantul.satu_data_base_url', 'https://data.bantulkab.go.id/api/indikator');
        $indicators = (array) config('bantul.rainfall_indicators', []);

        $targets = [];
        foreach ($indicators as $kelompok => $conf) {
            $instansiCode = (string) ($conf['instansi_code'] ?? '');
            foreach ($conf['id_data'] ?? [] as $idData) {
                $targets[] = [
                    'id_data'       => (string) $idData,
                    'instansi_code' => $instansiCode,
                    'kelompok'      => (string) $kelompok,
                ];
            }
        }

        $total   = count($targets);
        $okCount = 0;
        $rows    = [];

        $this->info("Memeriksa {$total} endpoint Satu Data (dry-run, tidak ada data yang disimpan)...");
        $bar = $this->output->createProgressBar($total);
        $bar->start();

        foreach ($targets as $index => $target) {
            $url   = rtrim($baseUrl, '/').'/'.$target['id_data'];
            $start = microtime(true);

            try {
                $request = Http::timeout($timeout)
                    ->acceptJson()
                    ->withHeaders([
                        'User-Agent' => 'BantulFloodIntelligence/2.0 (Diskominfo Bantul)',
                    ])
                    ->retry(2, 500, throw: false);

                if (! config('bantul.satu_data_verify_ssl', false)) {
                    $request = $request->withoutVerifying();
                }

                $response = $request->get($url, ['instansi_code' => $target['instansi_code']]);

                $latencyMs  = (int) round((microtime(true) - $start) * 1000);
                $httpStatus = $response->status();
                $isOk       = $response->successful();

                if ($isOk) {
                    $okCount++;
                    $statusLabel = '<info>OK</info>';
                } else {
                    $statusLabel = "<comment>HTTP {$httpStatus}</comment>";
                }

                $rows[] = [
                    $target['id_data'],
                    $target['kelompok'],
                    $statusLabel,
                    $httpStatus,
                    "{$latencyMs} ms",
                ];
            } catch (Throwable $e) {
                $latencyMs = (int) round((microtime(true) - $start) * 1000);
                $rows[]    = [
                    $target['id_data'],
                    $target['kelompok'],
                    '<fg=red>ERROR</>',
                    '-',
                    substr($e->getMessage(), 0, 60)." ({$latencyMs} ms)",
                ];
            }

            $bar->advance();

            if ($delayMs > 0 && $index < ($total - 1)) {
                usleep($delayMs * 1000);
            }
        }

        $bar->finish();
        $this->newLine(2);

        $this->table(['ID Data', 'Kelompok', 'Status', 'HTTP', 'Latensi'], $rows);
        $this->newLine();

        $failedDry = $total - $okCount;

        $this->info(sprintf(
            '[DRY-RUN] %d/%d endpoint tersedia | %d tidak terjangkau | Tidak ada data yang dimodifikasi.',
            $okCount, $total, $failedDry
        ));

        // Exit 0 jika semua OK, exit 1 jika ada yang gagal (untuk CI/CD)
        return $failedDry === 0 ? self::SUCCESS : self::FAILURE;
    }
}
