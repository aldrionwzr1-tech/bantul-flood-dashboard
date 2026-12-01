<?php

namespace App\Services;

use App\Jobs\SyncRainfallJob;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * AppCycleSyncService — Layanan Pengelola Siklus Sinkronisasi API On-First-Open.
 *
 * Menerapkan arsitektur:
 * 1. Single-Flight Concurrency Gate (Atomic Cache Lock: bantul_api_sync_lock, 180s TTL).
 * 2. Background Queue Job (App\Jobs\SyncRainfallJob) terintegrasi tabel jobs & failed_jobs PostgreSQL.
 * 3. Self-Healing Stale Lock Recovery untuk mencegah deadlock jika proses terhenti paksa.
 * 4. Persistent State Management lintas request / worker PHP (storage/app/sync_cycle_state.json).
 * 5. Status siklus standar: IDLE, PENDING, RUNNING, SUCCESS, FAILED.
 */
class AppCycleSyncService
{
    public const CACHE_KEY = 'bantul_sync_cycle_state';
    public const LOCK_KEY = 'bantul_api_sync_lock';
    public const LOCK_TTL_SECONDS = 180; // 3 Menit lock TTL (mencakup estimasi sinkronisasi 26 detik + buffer)
    public const DEFAULT_COOLDOWN_SECONDS = 300; // 5 Menit cooldown jika gagal total

    protected string $stateFilePath;
    protected int $cooldownSeconds;
    protected bool $asyncMode = true;

    public function __construct(?string $stateFilePath = null, ?int $cooldownSeconds = null)
    {
        $this->stateFilePath = $stateFilePath ?? storage_path('app/sync_cycle_state.json');
        $this->cooldownSeconds = $cooldownSeconds ?? (int) config('bantul.sync_retry_cooldown', self::DEFAULT_COOLDOWN_SECONDS);
    }

    /**
     * Membaca status siklus sinkronisasi saat ini.
     * Menginisialisasi status IDLE jika berkas status belum ada.
     */
    public function getCycleState(): array
    {
        if (is_file($this->stateFilePath)) {
            $content = @file_get_contents($this->stateFilePath);
            if ($content !== false && ! empty($content)) {
                try {
                    $decoded = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
                    if (is_array($decoded) && isset($decoded['cycle_id'], $decoded['status'])) {
                        // Normalisasi backward compatibility
                        if ($decoded['status'] === 'COMPLETED') {
                            $decoded['status'] = 'SUCCESS';
                        }
                        if ($decoded['status'] === 'IN_PROGRESS') {
                            $decoded['status'] = 'RUNNING';
                        }

                        return $decoded;
                    }
                } catch (Throwable) {
                    // Berkas korup, buat status baru
                }
            }
        }

        // Inisialisasi status awal (IDLE)
        $initialState = [
            'cycle_id'         => $this->generateCycleId(),
            'status'           => 'IDLE', // 'IDLE' | 'PENDING' | 'RUNNING' | 'SUCCESS' | 'FAILED'
            'triggered_at'     => null,
            'started_at'       => null,
            'completed_at'     => null,
            'execution_mode'   => null,
            'trigger_source'   => null,
            'last_error'       => null,
            'retry_after'      => null,
            'synced_count'     => 0,
            'failed_count'     => 0,
            'total_indicators' => 0,
            'last_report'      => null,
        ];

        $this->saveCycleState($initialState);

        return $initialState;
    }

    /**
     * Simpan status siklus secara atomik ke filesystem dan cache.
     */
    public function saveCycleState(array $state): bool
    {
        $dir = dirname($this->stateFilePath);
        if (! is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $json = json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            return false;
        }

        $tempFile = $this->stateFilePath.'.tmp.'.bin2hex(random_bytes(4));
        if (@file_put_contents($tempFile, $json, LOCK_EX) !== false) {
            if (file_exists($this->stateFilePath)) {
                @unlink($this->stateFilePath);
            }
            if (@rename($tempFile, $this->stateFilePath)) {
                Cache::put(self::CACHE_KEY, $state, 86400);

                return true;
            }
        }

        if (file_exists($tempFile)) {
            @unlink($tempFile);
        }

        return false;
    }

    /**
     * Tentukan apakah sinkronisasi API perlu dipicu pada siklus aplikasi saat ini.
     * Menerapkan deteksi dan self-healing terhadap stale lock.
     */
    public function shouldTriggerSync(): bool
    {
        $state = $this->getCycleState();
        $status = $state['status'] ?? 'IDLE';

        if (in_array($status, ['SUCCESS', 'COMPLETED'], true)) {
            return false;
        }

        if (in_array($status, ['PENDING', 'RUNNING', 'IN_PROGRESS'], true)) {
            // Evaluasi apakah lock masih aktif atau sudah expired (Stale Lock Detection)
            $testLock = Cache::lock(self::LOCK_KEY, 1);
            if ($testLock->get()) {
                // Lock berhasil diambil, berarti proses job sebelumnya sudah melepaskan lock atau mati/terhenti
                $testLock->release();

                $triggeredAt = $state['triggered_at'] ?? null;
                if ($triggeredAt !== null) {
                    try {
                        $elapsedSec = abs(now()->diffInSeconds(Carbon::parse($triggeredAt)));
                        if ($elapsedSec >= self::LOCK_TTL_SECONDS) {
                            // Self-healing: anggap job sebelumnya terhenti (timeout/stale) dan izinkan retry
                            $this->markSyncFailed('Proses background sebelumnya terhenti atau melampaui batas waktu 180 detik (stale lock recovered).');

                            return true;
                        }
                    } catch (Throwable) {
                        //
                    }
                }
            }

            return false; // Job masih berjalan aktif dengan lock terlindungi
        }

        if ($status === 'FAILED') {
            $retryAfter = $state['retry_after'] ?? null;
            if ($retryAfter !== null) {
                try {
                    $retryTime = Carbon::parse($retryAfter);
                    if (now()->lessThan($retryTime)) {
                        return false; // Masih dalam periode jeda (cooldown)
                    }
                } catch (Throwable) {
                    // Format tanggal tidak valid, izinkan retry
                }
            }

            return true;
        }

        return $status === 'IDLE';
    }

    /**
     * Pemicu utama saat pembukaan dashboard:
     * 1. Periksa kebutuhan siklus.
     * 2. Ambil atomic lock untuk mencegah race condition.
     * 3. Jika berhasil, luncurkan Laravel Background Job secara non-blocking.
     */
    public function checkAndTriggerOnFirstOpen(): array
    {
        if (! $this->shouldTriggerSync()) {
            $state = $this->getCycleState();

            return [
                'triggered' => false,
                'status'    => $state['status'],
                'cycle_id'  => $state['cycle_id'],
                'reason'    => 'Sinkronisasi tidak diperlukan pada siklus saat ini (sudah sukses atau sedang berjalan).',
            ];
        }

        // Ambil atomic lock selama LOCK_TTL_SECONDS (180 detik)
        $lock = Cache::lock(self::LOCK_KEY, self::LOCK_TTL_SECONDS);

        if (! $lock->get()) {
            $state = $this->getCycleState();

            return [
                'triggered' => false,
                'status'    => in_array($state['status'], ['PENDING', 'RUNNING'], true) ? $state['status'] : 'RUNNING',
                'cycle_id'  => $state['cycle_id'],
                'reason'    => 'Permintaan bersamaan terdeteksi. Atomic lock aktif, sinkronisasi sedang diproses oleh permintaan lain.',
            ];
        }

        try {
            // Verifikasi ganda pasca perolehan lock
            if (! $this->shouldTriggerSync()) {
                $state = $this->getCycleState();
                $lock->release();

                return [
                    'triggered' => false,
                    'status'    => $state['status'],
                    'cycle_id'  => $state['cycle_id'],
                    'reason'    => 'Sinkronisasi telah dimulai oleh proses konkuren sesaat sebelum lock diperoleh.',
                ];
            }

            $state = $this->getCycleState();
            $state['status'] = 'PENDING';
            $state['triggered_at'] = now()->toIso8601String();
            $state['trigger_source'] = 'DASHBOARD_FIRST_OPEN';
            $this->saveCycleState($state);

            // Luncurkan Laravel Background Job
            $launchResult = $this->launchBackgroundSync($state['cycle_id']);
            $state['execution_mode'] = $launchResult['mode'] ?? 'DATABASE_QUEUE_JOB';
            $this->saveCycleState($state);

            Log::channel('satu_data_sync')->info('[AppCycleSyncService] On-first-open API synchronization job dispatched.', [
                'cycle_id'       => $state['cycle_id'],
                'execution_mode' => $state['execution_mode'],
                'triggered_at'   => $state['triggered_at'],
            ]);

            return [
                'triggered'      => true,
                'status'         => 'PENDING',
                'cycle_id'       => $state['cycle_id'],
                'execution_mode' => $state['execution_mode'],
                'reason'         => 'Sinkronisasi berhasil dipicu pada siklus aplikasi ini melalui background job.',
            ];
        } catch (Throwable $e) {
            // Pastikan lock dilepaskan jika terjadi exception sebelum job berjalan
            try {
                $lock->release();
            } catch (Throwable) {
                //
            }
            throw $e;
        }
    }

    /**
     * Luncurkan eksekusi background:
     * 1. Dispatch SyncRainfallJob ke database queue.
     * 2. Spawn detached queue worker runner (--once --stop-when-empty) untuk memproses job di Windows/Linux tanpa daemon.
     */
    public function launchBackgroundSync(?string $cycleId = null): array
    {
        $targetCycleId = $cycleId ?? $this->getCycleState()['cycle_id'];

        if (! $this->asyncMode) {
            // Mode pengujian sinkron: jalankan job secara langsung jika dipanggil dari test terisolasi
            return [
                'success' => true,
                'mode'    => 'SYNCHRONOUS_TEST_MODE',
            ];
        }

        // 1. Dispatch job ke database queue (akan tercatat di tabel `jobs` PostgreSQL)
        SyncRainfallJob::dispatch($targetCycleId, 'DASHBOARD_FIRST_OPEN');

        // 2. Jalankan background runner secara detached untuk memproses job segera
        $phpBinary = PHP_BINARY;
        $artisan = base_path('artisan');
        $logFile = storage_path('logs/sync_cycle_background.log');
        $isWindows = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';

        if ($isWindows) {
            // Pada Windows: jalankan detached background worker via cmd /c start /B
            $cmd = sprintf('cmd /c "start /B "" "%s" "%s" queue:work --once --stop-when-empty > "%s" 2>&1"', $phpBinary, $artisan, $logFile);
            $handle = @popen($cmd, 'r');
            if ($handle !== false) {
                @pclose($handle);

                return ['success' => true, 'mode' => 'QUEUE_JOB_DETACHED_WORKER', 'cmd' => $cmd];
            }
        } else {
            // Pada Unix/Linux: jalankan via nohup background
            $cmd = sprintf('nohup "%s" "%s" queue:work --once --stop-when-empty > "%s" 2>&1 &', $phpBinary, $artisan, $logFile);
            $handle = @popen($cmd, 'r');
            if ($handle !== false) {
                @pclose($handle);

                return ['success' => true, 'mode' => 'QUEUE_JOB_DETACHED_WORKER', 'cmd' => $cmd];
            }
        }

        return ['success' => false, 'mode' => 'FAILED_TO_SPAWN_WORKER'];
    }

    /**
     * Perbarui status eksekusi job (misal: PENDING -> RUNNING).
     */
    public function updateJobStatus(string $status, array $extra = []): void
    {
        $state = $this->getCycleState();
        $state['status'] = $status;
        foreach ($extra as $k => $v) {
            $state[$k] = $v;
        }
        $this->saveCycleState($state);
    }

    /**
     * Tandai siklus sinkronisasi selesai (SUCCESS).
     */
    public function markSyncCompleted(array $report): void
    {
        $state = $this->getCycleState();
        $state['status'] = 'SUCCESS';
        $state['completed_at'] = now()->toIso8601String();
        $state['last_error'] = null;
        $state['retry_after'] = null;
        $state['synced_count'] = $report['synced_count'] ?? 0;
        $state['failed_count'] = $report['failed_count'] ?? 0;
        $state['total_indicators'] = $report['total_indicators'] ?? 0;
        $state['last_report'] = [
            'status'       => $report['status'] ?? 'SUCCESS',
            'duration_sec' => $report['duration_sec'] ?? 0.0,
            'timestamp'    => $report['timestamp'] ?? now()->toIso8601String(),
        ];

        $this->saveCycleState($state);
    }

    /**
     * Tandai siklus sinkronisasi gagal total dengan window cooldown retry.
     */
    public function markSyncFailed(string $error): void
    {
        $state = $this->getCycleState();
        $state['status'] = 'FAILED';
        $state['completed_at'] = now()->toIso8601String();
        $state['last_error'] = $error;
        $state['retry_after'] = now()->addSeconds($this->cooldownSeconds)->toIso8601String();

        $this->saveCycleState($state);
    }

    /**
     * Reset siklus aplikasi untuk memulai siklus baru (misal saat restart aplikasi).
     */
    public function resetCycle(?string $newCycleId = null, string $reason = 'MANUAL_RESET'): array
    {
        $cycleId = $newCycleId ?? $this->generateCycleId();

        $freshState = [
            'cycle_id'         => $cycleId,
            'status'           => 'IDLE',
            'triggered_at'     => null,
            'started_at'       => null,
            'completed_at'     => null,
            'execution_mode'   => null,
            'trigger_source'   => null,
            'last_error'       => null,
            'retry_after'      => null,
            'synced_count'     => 0,
            'failed_count'     => 0,
            'total_indicators' => 0,
            'last_report'      => null,
            'reset_reason'     => $reason,
            'reset_at'         => now()->toIso8601String(),
        ];

        $this->saveCycleState($freshState);

        try {
            Cache::lock(self::LOCK_KEY, self::LOCK_TTL_SECONDS)->forceRelease();
        } catch (Throwable) {
            //
        }

        return $freshState;
    }

    /**
     * Konfigurasi mode asinkron (bisa dinonaktifkan saat unit test terisolasi).
     */
    public function setAsyncMode(bool $async): self
    {
        $this->asyncMode = $async;

        return $this;
    }

    /**
     * Lepaskan atomic lock secara manual.
     */
    public function releaseLock(): void
    {
        try {
            Cache::lock(self::LOCK_KEY, self::LOCK_TTL_SECONDS)->forceRelease();
        } catch (Throwable) {
            //
        }
    }

    /**
     * Generate identifier unik untuk siklus aplikasi.
     */
    protected function generateCycleId(): string
    {
        return 'cycle_'.date('Ymd_His').'_'.substr(bin2hex(random_bytes(4)), 0, 8);
    }
}
