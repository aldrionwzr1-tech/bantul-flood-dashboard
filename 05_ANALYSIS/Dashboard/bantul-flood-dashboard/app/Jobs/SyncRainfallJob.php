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
                'timeout'  => 30,
                'delay_ms' => 100,
                'force'    => false,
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
        } catch (Throwable $e) {
            $this->failed($e);
            throw $e;
        } finally {
            // Lepaskan atomic lock setelah proses selesai sepenuhnya
            try {
                Cache::lock(AppCycleSyncService::LOCK_KEY, AppCycleSyncService::LOCK_TTL_SECONDS)->forceRelease();
            } catch (Throwable) {
                // Abaikan jika lock sudah kadaluarsa
            }
        }
    }

    /**
     * Penanganan ketika job mengalami kegagalan / unhandled exception.
     */
    public function failed(?Throwable $exception): void
    {
        $errorMsg = $exception ? $exception->getMessage() : 'Pengecualian tidak diketahui saat eksekusi background job.';
        Log::channel('satu_data_sync')->error("[SyncRainfallJob] Background job gagal dieksekusi: {$errorMsg}");

        try {
            $cycleService = app(AppCycleSyncService::class);
            $cycleService->markSyncFailed($errorMsg);
        } catch (Throwable) {
            //
        }

        try {
            Cache::lock(AppCycleSyncService::LOCK_KEY, AppCycleSyncService::LOCK_TTL_SECONDS)->forceRelease();
        } catch (Throwable) {
            //
        }
    }
}
