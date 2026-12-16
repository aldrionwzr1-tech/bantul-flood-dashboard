<?php

namespace App\Services;

use App\Jobs\SyncRainfallJob;
use App\Jobs\UpdateDataJob;
use App\Models\SyncCycle;
use Carbon\Carbon;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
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
    public const LOCK_TTL_SECONDS = 300; // 5 Menit lock TTL (menutup job maksimum + margin)
    public const WORKER_TIMEOUT_SECONDS = 235; // < retry_after (240) agar job tidak dijalankan ganda
    public const UPDATE_COOLDOWN_SECONDS = 86400; // 24 jam sejak sinkronisasi penuh terakhir yang berhasil
    public const DEFAULT_COOLDOWN_SECONDS = 300; // 5 Menit cooldown jika gagal total
    public const DEFAULT_SYNC_TTL_SECONDS = 604800; // 7 Hari TTL sinkronisasi otomatis
    public const SYNC_QUEUE = 'rainfall_sync';

    protected string $stateFilePath;
    protected int $cooldownSeconds;
    protected int $syncTtlSeconds;
    protected bool $asyncMode = true;
    private ?bool $syncCycleTableExists = null;

    public function __construct(?string $stateFilePath = null, ?int $cooldownSeconds = null, ?int $syncTtlSeconds = null)
    {
        $this->stateFilePath = $stateFilePath ?? storage_path('app/sync_cycle_state.json');
        $this->cooldownSeconds = $cooldownSeconds ?? (int) config('bantul.sync_retry_cooldown', self::DEFAULT_COOLDOWN_SECONDS);
        $this->syncTtlSeconds = $syncTtlSeconds ?? (int) config('bantul.sync_ttl_seconds', self::DEFAULT_SYNC_TTL_SECONDS);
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
            if ($this->syncTtlSeconds <= 0) {
                return false;
            }

            $completedAt = $state['completed_at'] ?? null;
            if ($completedAt === null || trim((string) $completedAt) === '') {
                return true;
            }

            try {
                $completedTime = Carbon::parse($completedAt);

                return now()->greaterThanOrEqualTo($completedTime->copy()->addSeconds($this->syncTtlSeconds));
            } catch (Throwable) {
                return true;
            }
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
            $this->persistSyncCycle($state, [
                'status' => 'PENDING',
                'trigger_source' => $state['trigger_source'],
            ]);

            // Luncurkan Laravel Background Job
            $launchResult = $this->launchBackgroundSync($state['cycle_id']);
            if (! ($launchResult['success'] ?? false)) {
                $this->markSyncFailed('Gagal meluncurkan background worker sinkronisasi.');
                $this->releaseLock($lock);

                return [
                    'triggered'      => false,
                    'status'         => 'FAILED',
                    'cycle_id'       => $state['cycle_id'],
                    'execution_mode' => $launchResult['mode'] ?? 'FAILED_TO_SPAWN_WORKER',
                    'reason'         => 'Gagal meluncurkan background worker sinkronisasi.',
                ];
            }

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

        // 1. Dispatch job ke database queue khusus sinkronisasi curah hujan
        SyncRainfallJob::dispatch($targetCycleId, 'DASHBOARD_FIRST_OPEN')->onQueue(self::SYNC_QUEUE);

        return $this->spawnQueueWorker();
    }

    /**
     * Luncurkan job pembaruan seluruh sumber (manual).
     */
    public function launchUpdateJob(string $cycleId, array $sources): array
    {
        if (! $this->asyncMode) {
            return ['success' => true, 'mode' => 'SYNCHRONOUS_TEST_MODE'];
        }

        UpdateDataJob::dispatch($cycleId, $sources, 'MANUAL_BUTTON')->onQueue(self::SYNC_QUEUE);

        return $this->spawnQueueWorker();
    }

    /**
     * Mulai siklus pembaruan manual. Memakai lock yang sama dengan first-open
     * agar tidak ada dua siklus sinkronisasi berjalan bersamaan.
     */
    public function startManualUpdate(array $sources = ['rainfall', 'wfs'], string $triggerSource = 'MANUAL_BUTTON'): array
    {
        $this->reconcileStaleCycles();

        $lock = $this->acquireLock();
        if ($lock === null) {
            $state = $this->getCycleState();

            return [
                'started' => false,
                'reason' => 'LOCK_ACTIVE',
                'status' => in_array($state['status'] ?? '', ['PENDING', 'RUNNING'], true) ? $state['status'] : 'RUNNING',
                'cycle_id' => $state['cycle_id'] ?? null,
            ];
        }

        // Cooldown 24 jam diperiksa SETELAH lock diperoleh agar tidak ada TOCTOU.
        $lastSuccess = $this->getLastFullSuccessAt();
        if ($lastSuccess !== null) {
            $nextAllowed = $lastSuccess->copy()->addSeconds(self::UPDATE_COOLDOWN_SECONDS);
            if (now()->lessThan($nextAllowed)) {
                $remaining = max(0, $nextAllowed->getTimestamp() - now()->getTimestamp());
                $this->releaseLock($lock);

                return [
                    'started' => false,
                    'reason' => 'COOLDOWN_ACTIVE',
                    'status' => 'COOLDOWN',
                    'last_success_at' => $lastSuccess->toIso8601String(),
                    'next_allowed_at' => $nextAllowed->toIso8601String(),
                    'remaining_seconds' => $remaining,
                ];
            }
        }

        $cycleId = $this->generateCycleId();

        try {
            $state = [
                'cycle_id' => $cycleId,
                'status' => 'PENDING',
                'triggered_at' => now()->toIso8601String(),
                'started_at' => null,
                'completed_at' => null,
                'execution_mode' => null,
                'trigger_source' => $triggerSource,
                'last_error' => null,
                'retry_after' => null,
                'synced_count' => 0,
                'failed_count' => 0,
                'total_indicators' => 0,
                'last_report' => null,
            ];
            $this->saveCycleState($state);
            $this->persistSyncCycle($state, ['status' => 'PENDING', 'trigger_source' => $triggerSource]);

            $launch = $this->launchUpdateJob($cycleId, $sources);
            if (! ($launch['success'] ?? false)) {
                $this->completeUpdateCycle($cycleId, ['status' => 'FAILED', 'error_message' => 'Gagal meluncurkan job pembaruan data.']);
                $this->releaseLock($lock);

                return ['started' => false, 'reason' => 'DISPATCH_FAILED', 'cycle_id' => $cycleId, 'status' => 'FAILED'];
            }

            $state['execution_mode'] = $launch['mode'] ?? 'DATABASE_QUEUE_JOB';
            $this->saveCycleState($state);

            return [
                'started' => true,
                'cycle_id' => $cycleId,
                'status' => 'PENDING',
                'sources' => array_values($sources),
                'execution_mode' => $state['execution_mode'],
            ];
        } catch (Throwable $e) {
            $this->completeUpdateCycle($cycleId, ['status' => 'FAILED', 'error_message' => $e->getMessage()]);
            $this->releaseLock($lock);

            return ['started' => false, 'reason' => 'EXCEPTION', 'cycle_id' => $cycleId, 'status' => 'FAILED', 'message' => $e->getMessage()];
        }
    }

    /**
     * Finalisasi siklus pembaruan: state file + sync_cycles (PostgreSQL).
     */
    public function completeUpdateCycle(string $cycleId, array $summary): void
    {
        $state = $this->getCycleState();
        if (($state['cycle_id'] ?? null) === $cycleId) {
            $state['status'] = $summary['status'] ?? 'FAILED';
            $state['completed_at'] = now()->toIso8601String();
            $state['last_error'] = $summary['error_message'] ?? null;
            $state['synced_count'] = $summary['synced_count'] ?? 0;
            $state['failed_count'] = $summary['failed_count'] ?? 0;
            $this->saveCycleState($state);
        }

        $this->updateSyncCycleRecord($cycleId, [
            'status' => $summary['status'] ?? 'FAILED',
            'rainfall_status' => $summary['rainfall_status'] ?? null,
            'wfs_status' => $summary['wfs_status'] ?? null,
            'idw_status' => $summary['idw_status'] ?? null,
            'synced_count' => (int) ($summary['synced_count'] ?? 0),
            'failed_count' => (int) ($summary['failed_count'] ?? 0),
            'completed_at' => now(),
            'error_message' => $summary['error_message'] ?? null,
        ]);
    }

    public function getLatestCycleRecord(): ?array
    {
        if (! $this->syncCycleTableExists()) {
            return null;
        }

        try {
            return SyncCycle::query()->orderByDesc('cycle_id')->first()?->toArray();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Waktu sinkronisasi PENUH terakhir yang berhasil.
     * Hanya baris dengan keempat status SUCCESS yang dihitung.
     */
    public function getLastFullSuccessAt(): ?Carbon
    {
        if (! $this->syncCycleTableExists()) {
            return null;
        }

        try {
            $value = SyncCycle::query()
                ->where('status', 'SUCCESS')
                ->where('rainfall_status', 'SUCCESS')
                ->where('wfs_status', 'SUCCESS')
                ->where('idw_status', 'SUCCESS')
                ->max('completed_at');

            return $value !== null && $value !== ''
                ? Carbon::parse((string) $value, config('app.timezone'))->setTimezone((string) config('app.timezone'))
                : null;
        } catch (Throwable $e) {
            Log::channel('satu_data_sync')->warning('[AppCycleSyncService] Gagal membaca keberhasilan penuh terakhir: '.$e->getMessage());

            return null;
        }
    }

    /**
     * Jendela pembaruan 24 jam untuk endpoint status.
     *
     * @return array{last_success_at: ?string, next_allowed_at: ?string, remaining_seconds: int, can_update: bool, is_running: bool}
     */
    public function getUpdateWindow(): array
    {
        $lastSuccess = $this->getLastFullSuccessAt();
        $now = now();
        $nextAllowed = $lastSuccess?->copy()->addSeconds(self::UPDATE_COOLDOWN_SECONDS);
        $remaining = $nextAllowed !== null
            ? max(0, $nextAllowed->getTimestamp() - $now->getTimestamp())
            : 0;

        $state = $this->getCycleState();
        $isRunning = in_array($state['status'] ?? '', ['PENDING', 'RUNNING'], true);

        return [
            'last_success_at' => $lastSuccess?->toIso8601String(),
            'next_allowed_at' => $nextAllowed?->toIso8601String(),
            'remaining_seconds' => $remaining,
            'can_update' => $remaining === 0 && ! $isRunning,
            'is_running' => $isRunning,
        ];
    }

    /**
     * Tandai job masih aktif. Heartbeat adalah sinyal sekunder, BUKAN pengganti lock.
     * Mengembalikan false bila siklus sudah tidak berwenang (berbeda atau terminal).
     */
    public function heartbeat(string $cycleId): bool
    {
        $state = $this->getCycleState();
        if (($state['cycle_id'] ?? null) !== $cycleId) {
            return false;
        }
        if (in_array(strtoupper((string) ($state['status'] ?? '')), ['SUCCESS', 'PARTIAL', 'FAILED'], true)) {
            return false;
        }

        $state['heartbeat_at'] = now()->toIso8601String();
        $this->saveCycleState($state);

        if ($this->syncCycleTableExists()) {
            try {
                SyncCycle::query()->whereKey($cycleId)->update(['updated_at' => now()]);
            } catch (Throwable $e) {
                Log::channel('satu_data_sync')->warning('[AppCycleSyncService] Gagal memperbarui heartbeat: '.$e->getMessage());
            }
        }

        return true;
    }

    /**
     * Rekonsiliasi siklus PENDING/RUNNING yang melewati TTL ketika lock benar-benar bebas.
     * Siklus aktif tidak pernah ditandai gagal karena lock tidak dapat diambil.
     *
     * @return array<int, string> cycle_id yang direkonsiliasi
     */
    public function reconcileStaleCycles(?int $ttlSeconds = null): array
    {
        if (! $this->syncCycleTableExists()) {
            return [];
        }

        $cutoff = now()->subSeconds(($ttlSeconds ?? self::LOCK_TTL_SECONDS) + 60);

        try {
            $candidates = SyncCycle::query()
                ->whereIn('status', ['PENDING', 'RUNNING'])
                ->where(function ($query) use ($cutoff): void {
                    $query->where('started_at', '<', $cutoff)
                        ->orWhere(function ($q) use ($cutoff): void {
                            $q->whereNull('started_at')->where('created_at', '<', $cutoff);
                        });
                })
                // Heartbeat: baris yang diperbarui baru-baru ini tidak boleh dianggap basi.
                ->where('updated_at', '<', $cutoff)
                ->get();
        } catch (Throwable) {
            return [];
        }

        if ($candidates->isEmpty()) {
            return [];
        }

        // Probe singkat: hanya lanjut bila tidak ada proses yang memegang lock.
        $probe = Cache::lock(self::LOCK_KEY, 5);
        if (! $probe->get()) {
            return [];
        }

        $reconciled = [];
        try {
            foreach ($candidates as $cycle) {
                $cycle->fill([
                    'status' => 'FAILED',
                    'error_message' => 'Siklus basi direkonsiliasi: melewati TTL tanpa proses aktif.',
                    'completed_at' => now(),
                ])->save();
                $reconciled[] = (string) $cycle->cycle_id;

                $state = $this->getCycleState();
                if (($state['cycle_id'] ?? null) === $cycle->cycle_id
                    && in_array($state['status'] ?? '', ['PENDING', 'RUNNING'], true)) {
                    $state['status'] = 'FAILED';
                    $state['completed_at'] = now()->toIso8601String();
                    $state['last_error'] = 'Siklus basi direkonsiliasi: melewati TTL tanpa proses aktif.';
                    $this->saveCycleState($state);
                }
            }
        } catch (Throwable $e) {
            Log::channel('satu_data_sync')->warning('[AppCycleSyncService] Rekonsiliasi siklus basi gagal: '.$e->getMessage());
        } finally {
            $probe->release();
        }

        return $reconciled;
    }

    private function updateSyncCycleRecord(string $cycleId, array $attributes): void
    {
        if (! $this->syncCycleTableExists()) {
            return;
        }

        try {
            SyncCycle::query()->updateOrCreate(['cycle_id' => $cycleId], $attributes);
        } catch (Throwable $e) {
            Log::channel('satu_data_sync')->warning('[AppCycleSyncService] Gagal memperbarui sync_cycles: '.$e->getMessage());
        }
    }

    /**
     * Spawn detached queue worker (Windows/Linux) untuk menguras antrean sync.
     */
    protected function spawnQueueWorker(): array
    {
        $phpBinary = PHP_BINARY;
        $artisan = base_path('artisan');
        $logFile = storage_path('logs/sync_cycle_background.log');
        $isWindows = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';
        $workerArgs = sprintf(
            'queue:work --queue=%s --stop-when-empty --tries=1 --timeout=%d',
            self::SYNC_QUEUE,
            self::WORKER_TIMEOUT_SECONDS
        );

        if ($isWindows) {
            // Pada Windows: jalankan detached background worker via cmd /c start /B
            $cmd = sprintf('cmd /c "start /B "" "%s" "%s" %s > "%s" 2>&1"', $phpBinary, $artisan, $workerArgs, $logFile);
            $handle = @popen($cmd, 'r');
            if ($handle !== false) {
                @pclose($handle);

                return ['success' => true, 'mode' => 'QUEUE_JOB_DETACHED_WORKER', 'cmd' => $cmd];
            }
        } else {
            // Pada Unix/Linux: jalankan via nohup background
            $cmd = sprintf('nohup "%s" "%s" %s > "%s" 2>&1 &', $phpBinary, $artisan, $workerArgs, $logFile);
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

        $this->persistSyncCycle($state, [
            'status' => $status,
            'trigger_source' => $state['trigger_source'] ?? null,
            'started_at' => $state['started_at'] ?? ($status === 'RUNNING' ? now() : null),
        ]);
    }

    /**
     * Tandai siklus sinkronisasi selesai.
     * Status terminal mengikuti hasil: SUCCESS, PARTIAL, atau FAILED.
     */
    public function markSyncCompleted(array $report): void
    {
        $state = $this->getCycleState();
        $terminal = $this->resolveTerminalStatus($report);
        $errorMessage = match ($terminal) {
            'SUCCESS' => null,
            'PARTIAL' => 'Sebagian indikator gagal disinkronkan; snapshot lokal dipertahankan.',
            default => 'Seluruh indikator gagal disinkronkan.',
        };

        $state['status'] = $terminal;
        $state['completed_at'] = now()->toIso8601String();
        $state['last_error'] = $errorMessage;
        $state['retry_after'] = null;
        $state['synced_count'] = $report['synced_count'] ?? 0;
        $state['failed_count'] = $report['failed_count'] ?? 0;
        $state['total_indicators'] = $report['total_indicators'] ?? 0;
        $state['last_report'] = [
            'status'       => $report['status'] ?? $terminal,
            'duration_sec' => $report['duration_sec'] ?? 0.0,
            'timestamp'    => $report['timestamp'] ?? now()->toIso8601String(),
        ];

        $this->saveCycleState($state);
        $this->persistSyncCycle($state, [
            'status' => $terminal,
            'rainfall_status' => $terminal,
            'completed_at' => $state['completed_at'],
            'synced_count' => (int) $state['synced_count'],
            'failed_count' => (int) $state['failed_count'],
            'error_message' => $errorMessage,
        ]);
    }

    /**
     * Tentukan status terminal dari laporan sinkronisasi.
     */
    public function resolveTerminalStatus(array $report): string
    {
        $failed = max(0, (int) ($report['failed_count'] ?? 0));
        $synced = max(0, (int) ($report['synced_count'] ?? 0));
        $reported = strtoupper(trim((string) ($report['status'] ?? '')));

        if ($failed === 0 && in_array($reported, ['PARTIAL', 'FAILED'], true)) {
            return $reported;
        }
        if ($failed === 0) {
            return 'SUCCESS';
        }

        return $synced > 0 ? 'PARTIAL' : 'FAILED';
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
        $this->persistSyncCycle($state, [
            'status' => 'FAILED',
            'rainfall_status' => 'FAILED',
            'completed_at' => $state['completed_at'],
            'error_message' => $error,
        ]);
    }

    /**
     * Cermin status siklus ke PostgreSQL. No-op bila tabel belum tersedia
     * (kompatibilitas lingkungan lama) dan tidak pernah menggagalkan alur utama.
     */
    private function persistSyncCycle(array $state, array $attributes = []): void
    {
        if (! $this->syncCycleTableExists()) {
            return;
        }

        try {
            $cycleId = (string) ($state['cycle_id'] ?? '');
            if ($cycleId === '') {
                return;
            }

            $cycle = SyncCycle::query()->firstOrCreate(
                ['cycle_id' => $cycleId],
                [
                    'trigger_source' => $state['trigger_source'] ?? 'UNKNOWN',
                    'status' => 'PENDING',
                ]
            );

            $clean = array_filter($attributes, static fn ($value): bool => $value !== null);
            if ($clean !== []) {
                $cycle->fill($clean)->save();
            }
        } catch (Throwable $e) {
            Log::channel('satu_data_sync')->warning('[AppCycleSyncService] Gagal menulis sync_cycles: '.$e->getMessage());
        }
    }

    private function syncCycleTableExists(): bool
    {
        if ($this->syncCycleTableExists === null) {
            try {
                $this->syncCycleTableExists = Schema::hasTable('sync_cycles');
            } catch (Throwable) {
                $this->syncCycleTableExists = false;
            }
        }

        return $this->syncCycleTableExists;
    }

    /**
     * Ambil atomic lock bersama untuk seluruh jalur sinkronisasi (On-First-Open & CLI/Scheduler).
     */
    public function acquireLock(): ?Lock
    {
        $lock = Cache::lock(self::LOCK_KEY, self::LOCK_TTL_SECONDS);

        return $lock->get() ? $lock : null;
    }

    /**
     * Lepaskan atomic lock bersama secara aman tanpa melempar exception.
     */
    public function releaseLock(?Lock $lock = null): void
    {
        try {
            if ($lock !== null) {
                $lock->release();
            } else {
                Cache::lock(self::LOCK_KEY, self::LOCK_TTL_SECONDS)->forceRelease();
            }
        } catch (Throwable) {
            // Abaikan jika lock sudah kadaluarsa atau dilepas oleh proses lain
        }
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
     * Generate identifier unik untuk siklus aplikasi.
     */
    protected function generateCycleId(): string
    {
        return 'cycle_'.date('Ymd_His').'_'.substr(bin2hex(random_bytes(4)), 0, 8);
    }
}
