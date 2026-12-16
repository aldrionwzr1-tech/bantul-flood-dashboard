<?php

namespace App\Jobs;

use App\Services\AppCycleSyncService;
use App\Services\RainfallDataService;
use App\Services\RainfallInterpolationService;
use App\Services\SyncAlertService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncRainfallJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Batas waktu eksekusi job dalam detik (3 menit).
     */
    public int $timeout = 180;

    /**
     * Jumlah percobaan maksimal (1 kali per dispatch, retry dikelola level siklus).
     */
    public int $tries = 1;

    /**
     * Penanda in-process agar failed() tidak dijalankan dua kali pada instance yang sama.
     */
    protected bool $failureHandled = false;

    public function __construct(
        public ?string $cycleId = null,
        public string $triggerSource = 'DASHBOARD_FIRST_OPEN'
    ) {}

    /**
     * Eksekusi job sinkronisasi di background.
     */
    public function handle(
        RainfallDataService $rainfallService,
        AppCycleSyncService $cycleService,
        SyncAlertService $alertService
    ): void {
        $currentState = $cycleService->getCycleState();
        if ($this->cycleId !== null && ($currentState['cycle_id'] ?? null) !== $this->cycleId) {
            Log::channel('satu_data_sync')->info('[SyncRainfallJob] Mengabaikan job usang: cycle_id tidak cocok dengan siklus aktif.', [
                'job_cycle_id'    => $this->cycleId,
                'active_cycle_id' => $currentState['cycle_id'] ?? null,
                'active_status'   => $currentState['status'] ?? null,
                'job_id'          => $this->job ? $this->job->getJobId() : 'direct',
            ]);

            return;
        }

        Log::channel('satu_data_sync')->info('[SyncRainfallJob] Memulai eksekusi sinkronisasi API curah hujan...', [
            'cycle_id'       => $this->cycleId,
            'trigger_source' => $this->triggerSource,
            'job_id'         => $this->job ? $this->job->getJobId() : 'direct',
        ]);

        // Perbarui status siklus menjadi RUNNING
        $cycleService->updateJobStatus('RUNNING', [
            'trigger_source' => $this->triggerSource,
            'started_at'     => now()->toIso8601String(),
        ]);

        try {
            $result = $rainfallService->syncFromApi([
                'timeout'           => RainfallDataService::DEFAULT_HTTP_TIMEOUT_SECONDS,
                'delay_ms'          => 100,
                'max_retries'       => RainfallDataService::DEFAULT_MAX_RETRIES,
                'max_total_seconds' => RainfallDataService::DEFAULT_MAX_SYNC_SECONDS,
                'force'             => false,
                'cycle_id'          => $this->cycleId,
            ]);

            // Pembaruan interpolasi spasial pasca-sinkronisasi (jika minimal 1 endpoint berhasil)
            if (($result['synced_count'] ?? 0) > 0) {
                try {
                    $interpolation = app(RainfallInterpolationService::class);
                    $interpolation->generateInterpolation();
                } catch (Throwable $ie) {
                    Log::channel('satu_data_sync')->warning('[SyncRainfallJob] Interpolasi IDW dilewati: '.$ie->getMessage());
                }

                $cycleService->markSyncCompleted($result);
                Log::channel('satu_data_sync')->info('[SyncRainfallJob] Sinkronisasi tuntas berhasil.', [
                    'synced' => $result['synced_count'],
                    'failed' => $result['failed_count'],
                ]);
            } else {
                $cycleService->markSyncFailed('Semua indikator API Satu Data gagal disinkronkan. Snapshot lokal dipertahankan.');
                Log::channel('satu_data_sync')->warning('[SyncRainfallJob] Seluruh indikator gagal disinkronkan.');
            }

            // Lepaskan atomic lock sekali setelah jalur normal selesai
            $cycleService->releaseLock();
        } catch (Throwable $e) {
            // Jika dipanggil langsung di luar Laravel Queue Worker, tangani failed() di sini
            if ($this->job === null) {
                $this->failed($e);
            }
            throw $e;
        }
    }

    /**
     * Penanganan ketika job mengalami kegagalan / unhandled exception.
     */
    public function failed(?Throwable $exception): void
    {
        if ($this->failureHandled) {
            return;
        }
        $this->failureHandled = true;

        $errorMsg = $exception ? $exception->getMessage() : 'Pengecualian tidak diketahui saat eksekusi background job.';
        Log::channel('satu_data_sync')->error("[SyncRainfallJob] Background job gagal dieksekusi: {$errorMsg}");

        try {
            $cycleService = app(AppCycleSyncService::class);
            $currentState = $cycleService->getCycleState();

            if ($this->cycleId !== null && ($currentState['cycle_id'] ?? null) !== $this->cycleId) {
                Log::channel('satu_data_sync')->warning('[SyncRainfallJob] Mengabaikan pembaruan status FAILED untuk job usang.', [
                    'job_cycle_id'    => $this->cycleId,
                    'active_cycle_id' => $currentState['cycle_id'] ?? null,
                ]);

                return;
            }

            $activeStatus = $currentState['status'] ?? 'IDLE';
            if (! in_array($activeStatus, ['IDLE', 'PENDING', 'RUNNING', 'IN_PROGRESS'], true)) {
                Log::channel('satu_data_sync')->info('[SyncRainfallJob] Status siklus sudah terminal, melewati transisi FAILED.', [
                    'cycle_id' => $currentState['cycle_id'] ?? null,
                    'status'   => $activeStatus,
                ]);

                return;
            }

            $cycleService->markSyncFailed($errorMsg);
            $cycleService->releaseLock();
        } catch (Throwable) {
            try {
                Cache::lock(AppCycleSyncService::LOCK_KEY, AppCycleSyncService::LOCK_TTL_SECONDS)->forceRelease();
            } catch (Throwable) {
                //
            }
        }
    }
}
