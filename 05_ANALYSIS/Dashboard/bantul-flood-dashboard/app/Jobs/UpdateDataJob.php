<?php

namespace App\Jobs;

use App\Services\AppCycleSyncService;
use App\Services\RainfallDataService;
use App\Services\RainfallInterpolationService;
use App\Services\UpdateNewsService;
use App\Services\WfsSyncService;
use App\Models\SyncCycle;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Orkestrasi pembaruan data manual:
 * rainfall → WFS → analisis IDW → invalidasi cache → status terminal.
 *
 * Hanya mengatur urutan; seluruh pengambilan/penyimpanan tetap memakai
 * RainfallDataService, WfsSyncService, dan RainfallInterpolationService.
 */
class UpdateDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Batas waktu harus di bawah LOCK_TTL_SECONDS (180 detik).
     */
    public int $timeout = 230;

    public int $tries = 1;

    public function __construct(
        public string $cycleId,
        public array $sources = ['rainfall', 'wfs'],
        public string $triggerSource = 'MANUAL_BUTTON'
    ) {}

    public function handle(
        RainfallDataService $rainfallService,
        WfsSyncService $wfsService,
        RainfallInterpolationService $interpolationService,
        AppCycleSyncService $cycleService
    ): void {
        $currentState = $cycleService->getCycleState();
        if (($currentState['cycle_id'] ?? null) !== $this->cycleId) {
            Log::channel('satu_data_sync')->info('[UpdateDataJob] Mengabaikan job usang: cycle_id tidak cocok dengan siklus aktif.', [
                'job_cycle_id' => $this->cycleId,
                'active_cycle_id' => $currentState['cycle_id'] ?? null,
            ]);

            return;
        }

        // Pembatalan aditif: siklus yang sudah terminal (mis. dispatch dinyatakan gagal)
        // tidak boleh diproses lagi oleh job yang terlambat berjalan.
        $cycleRecord = SyncCycle::query()->find($this->cycleId);
        if ($cycleRecord !== null
            && in_array(strtoupper((string) $cycleRecord->status), ['SUCCESS', 'PARTIAL', 'FAILED'], true)) {
            Log::channel('satu_data_sync')->info('[UpdateDataJob] Dibatalkan: siklus sudah berstatus terminal.', [
                'cycle_id' => $this->cycleId,
                'status' => $cycleRecord->status,
            ]);

            return;
        }

        $cycleService->updateJobStatus('RUNNING', [
            'trigger_source' => $this->triggerSource,
            'started_at' => now()->toIso8601String(),
        ]);

        $rainfallRequested = in_array('rainfall', $this->sources, true);
        $wfsRequested = in_array('wfs', $this->sources, true);

        $rainfallStatus = $rainfallRequested ? 'FAILED' : 'SKIPPED';
        $wfsStatus = $wfsRequested ? 'FAILED' : 'SKIPPED';
        $idwStatus = 'SKIPPED';
        $error = null;
        $rainfallResult = null;
        $ownershipLost = false;
        $lostReason = null;
        $jobStartedAt = microtime(true);
        $rainfallMs = null;
        $wfsMs = null;
        $idwMs = null;
        $rainfallChanges = null;
        $wfsChanges = ['total' => 0, 'layers' => []];
        $idwChanges = [
            'changed' => false,
            'tahun' => null,
            'status' => 'SKIPPED',
            'baris_baru' => 0,
            'baris_berubah' => 0,
            'baris_hilang' => 0,
        ];

        try {
            $rainfallStart = microtime(true);
            if ($rainfallRequested) {
                try {
                    $rainfallResult = $rainfallService->syncFromApi([
                        'timeout' => RainfallDataService::DEFAULT_HTTP_TIMEOUT_SECONDS,
                        'delay_ms' => 100,
                        'max_retries' => RainfallDataService::DEFAULT_MAX_RETRIES,
                        'max_total_seconds' => 90,
                        'force' => false,
                        'cycle_id' => $this->cycleId,
                    ]);
                    $rainfallStatus = $this->resolveRainfallStatus($rainfallResult);
                    $rainfallChanges = $rainfallResult['change_summary'] ?? null;
                } catch (Throwable $e) {
                    $rainfallStatus = 'FAILED';
                    $error = $e->getMessage();
                }
            }
            $rainfallMs = $rainfallRequested ? (int) round((microtime(true) - $rainfallStart) * 1000) : null;

            if ($wfsRequested) {
                $ownershipLost = ! $this->heartbeatAndAuthorize($cycleService);
                if ($ownershipLost) {
                    $lostReason = 'Kepemilikan siklus hilang sebelum tahap WFS; WFS dilewati.';
                    $wfsStatus = 'CANCELLED';
                }
            }

            $wfsStart = microtime(true);
            if ($wfsRequested && ! $ownershipLost) {
                $wfsLock = $wfsService->acquireLock();
                if ($wfsLock === null) {
                    $wfsStatus = 'SKIPPED_LOCKED';
                } else {
                    try {
                        $wfsResult = $wfsService->syncLayers([
                            'timeout' => 60,
                            'total_timeout' => 240,
                            'cycle_id' => $this->cycleId,
                        ]);
                        $wfsStatus = $this->resolveWfsStatus($wfsResult);

                        foreach (($wfsResult['layers'] ?? []) as $layerKey => $layerInfo) {
                            if (strtoupper((string) ($layerInfo['status'] ?? '')) !== 'SUCCESS') {
                                continue;
                            }
                            $inserted = (int) ($layerInfo['inserted'] ?? 0);
                            $updated = (int) ($layerInfo['updated'] ?? 0);
                            $deleted = (int) ($layerInfo['deleted'] ?? 0);
                            $changed = $inserted + $updated + $deleted;
                            if ($changed > 0) {
                                $wfsChanges['total'] += $changed;
                                $wfsChanges['layers'][$layerKey] = [
                                    'inserted' => $inserted,
                                    'updated' => $updated,
                                    'deleted' => $deleted,
                                ];
                            }
                        }
                    } catch (Throwable $e) {
                        $wfsStatus = 'FAILED';
                        $error ??= $e->getMessage();
                    } finally {
                        $wfsService->releaseLock($wfsLock);
                    }
                }
            }
            $wfsMs = $wfsRequested ? (int) round((microtime(true) - $wfsStart) * 1000) : null;

            // Analisis ulang hanya jika ada data curah hujan baru yang tersimpan.
            $hasNewRainfall = ($rainfallResult['synced_count'] ?? 0) > 0;
            $idwStart = microtime(true);
            if ($hasNewRainfall && ! $ownershipLost) {
                $ownershipLost = ! $this->heartbeatAndAuthorize($cycleService);
                if ($ownershipLost) {
                    $lostReason ??= 'Kepemilikan siklus hilang sebelum analisis IDW; IDW dilewati.';
                }
            }
            $idwBefore = null;
            $idwResult = null;
            if ($hasNewRainfall && $ownershipLost) {
                $idwStatus = 'CANCELLED';
            } elseif ($hasNewRainfall) {
                $idwBefore = $this->interpolationFingerprint();
                try {
                    $idwResult = $interpolationService->generateInterpolation();
                    $idwStatus = ! empty($idwResult['success']) ? 'SUCCESS' : 'FAILED';
                } catch (Throwable $e) {
                    $idwStatus = 'FAILED';
                    $error ??= $e->getMessage();
                }
            }
            $idwMs = $hasNewRainfall ? (int) round((microtime(true) - $idwStart) * 1000) : null;

            if ($idwBefore !== null) {
                $idwChanges = $this->diffInterpolation(
                    $idwBefore,
                    $this->interpolationFingerprint(),
                    (int) ($idwResult['year'] ?? 0),
                    $idwStatus
                );
            } else {
                $idwChanges['status'] = $idwStatus;
            }

            // Invalidasi cache setelah penyimpanan & analisis selesai.
            // Lewati bila kepemilikan hilang agar tidak mengganggu siklus baru.
            if (! $ownershipLost) {
                $rainfallService->clearCache();
                Cache::forget('data_source_meta_settlement_snapshot_kalurahan');
                Cache::forget('data_source_meta_settlement_snapshot_kapanewon');
            }
        } catch (Throwable $e) {
            $error ??= $e->getMessage();
            if ($rainfallRequested) {
                $rainfallStatus = 'FAILED';
            }
        } finally {
            $overall = $ownershipLost
                ? 'FAILED'
                : $this->resolveOverallStatus($rainfallStatus, $wfsStatus, $idwStatus);

            // Metrik durasi tahap untuk evaluasi anggaran waktu (tanpa skema baru).
            Log::channel('satu_data_sync')->info('[UpdateDataJob] Metrik durasi tahap', [
                'cycle_id' => $this->cycleId,
                'rainfall_ms' => $rainfallMs,
                'wfs_ms' => $wfsMs,
                'idw_ms' => $idwMs,
                'total_ms' => (int) round((microtime(true) - $jobStartedAt) * 1000),
                'status' => $overall,
                'rainfall_status' => $rainfallStatus,
                'wfs_status' => $wfsStatus,
                'idw_status' => $idwStatus,
            ]);

            $cycleService->completeUpdateCycle($this->cycleId, [
                'status' => $overall,
                'rainfall_status' => $rainfallStatus,
                'wfs_status' => $wfsStatus,
                'idw_status' => $idwStatus,
                'synced_count' => (int) ($rainfallResult['synced_count'] ?? 0),
                'failed_count' => (int) ($rainfallResult['failed_count'] ?? 0),
                'error_message' => $ownershipLost ? ($lostReason ?? 'Kepemilikan siklus hilang.') : $error,
            ]);

            if (! $ownershipLost) {
                try {
                    $completedAt = SyncCycle::query()->find($this->cycleId)?->completed_at?->toIso8601String();
                    app(UpdateNewsService::class)->publish(
                        $this->cycleId,
                        $overall,
                        [
                            'rainfall' => $rainfallChanges,
                            'wfs' => $wfsChanges,
                            'idw' => $idwChanges,
                        ],
                        $completedAt
                    );
                } catch (Throwable $newsError) {
                    Log::channel('satu_data_sync')->warning('[UpdateDataJob] Gagal menerbitkan berita: '.$newsError->getMessage());
                }
            }

            // Jangan melepas lock milik siklus yang lebih baru.
            if (($cycleService->getCycleState()['cycle_id'] ?? null) === $this->cycleId) {
                $cycleService->releaseLock();
            }
        }
    }

    /**
     * Fingerprint nilai interpolasi untuk mendeteksi perubahan aktual.
     *
     * @return array<string, ?float>
     */
    private function interpolationFingerprint(): array
    {
        try {
            return DB::table('fact_curah_hujan_interpolasi')
                ->get(['tingkat_wilayah', 'wilayah', 'tahun', 'curah_hujan_estimasi_mm'])
                ->mapWithKeys(fn ($row): array => [
                    strtoupper((string) $row->tingkat_wilayah).'|'.strtolower(trim((string) $row->wilayah)).'|'.(int) $row->tahun
                        => $row->curah_hujan_estimasi_mm !== null ? (float) $row->curah_hujan_estimasi_mm : null,
                ])
                ->all();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @param  array<string, ?float>  $before
     * @param  array<string, ?float>  $after
     * @return array{changed: bool, tahun: ?int, status: string, baris_baru: int, baris_berubah: int, baris_hilang: int}
     */
    private function diffInterpolation(array $before, array $after, int $year, string $status): array
    {
        $added = 0;
        $modified = 0;
        $removed = 0;

        foreach ($after as $key => $value) {
            if (! array_key_exists($key, $before)) {
                $added++;
            } elseif (abs((float) $before[$key] - (float) $value) > 0.0001) {
                $modified++;
            }
        }
        foreach ($before as $key => $value) {
            if (! array_key_exists($key, $after)) {
                $removed++;
            }
        }

        return [
            'changed' => ($added + $modified + $removed) > 0,
            'tahun' => $year > 0 ? $year : null,
            'status' => $status,
            'baris_baru' => $added,
            'baris_berubah' => $modified,
            'baris_hilang' => $removed,
        ];
    }

    /**
     * Heartbeat + verifikasi siklus masih berwenang. False berarti job harus berhenti menulis.
     */
    private function heartbeatAndAuthorize(AppCycleSyncService $cycleService): bool
    {
        if (! $cycleService->heartbeat($this->cycleId)) {
            return false;
        }

        try {
            $row = SyncCycle::query()->find($this->cycleId);
            if ($row === null) {
                return true; // kompatibilitas bila tabel/baris belum tersedia
            }

            return ! in_array(strtoupper((string) $row->status), ['SUCCESS', 'PARTIAL', 'FAILED'], true);
        } catch (Throwable) {
            return true;
        }
    }

    public function failed(?Throwable $exception): void
    {
        try {
            $cycleService = app(AppCycleSyncService::class);
            $cycleService->completeUpdateCycle($this->cycleId, [
                'status' => 'FAILED',
                'error_message' => $exception?->getMessage() ?? 'Job pembaruan data gagal tanpa detail.',
            ]);

            // Jangan melepas lock milik siklus yang lebih baru.
            if (($cycleService->getCycleState()['cycle_id'] ?? null) === $this->cycleId) {
                $cycleService->releaseLock();
            }
        } catch (Throwable) {
            // Tidak ada aksi tambahan; lock akan kedaluwarsa secara alami.
        }
    }

    private function resolveRainfallStatus(array $result): string
    {
        $synced = max(0, (int) ($result['synced_count'] ?? 0));
        $failed = max(0, (int) ($result['failed_count'] ?? 0));

        if ($synced > 0 && $failed === 0) {
            return 'SUCCESS';
        }
        if ($synced > 0) {
            return 'PARTIAL';
        }

        return 'FAILED';
    }

    private function resolveWfsStatus(array $result): string
    {
        return match (strtoupper((string) ($result['status'] ?? ''))) {
            'SUCCESS' => 'SUCCESS',
            'PARTIAL' => 'PARTIAL',
            default => 'FAILED',
        };
    }

    private function resolveOverallStatus(string $rainfall, string $wfs, string $idw): string
    {
        $parts = [];
        foreach ([$rainfall, $wfs] as $status) {
            if ($status === 'SKIPPED') {
                continue;
            }
            $parts[] = $status === 'SKIPPED_LOCKED' ? 'FAILED' : $status;
        }

        $hasSuccess = in_array('SUCCESS', $parts, true) || in_array('PARTIAL', $parts, true);
        if ($parts === []) {
            return 'FAILED';
        }

        $allSuccess = ! in_array('FAILED', $parts, true) && ! in_array('PARTIAL', $parts, true);
        if ($idw === 'FAILED') {
            return $hasSuccess ? 'PARTIAL' : 'FAILED';
        }
        if ($allSuccess) {
            return 'SUCCESS';
        }

        return $hasSuccess ? 'PARTIAL' : 'FAILED';
    }
}
