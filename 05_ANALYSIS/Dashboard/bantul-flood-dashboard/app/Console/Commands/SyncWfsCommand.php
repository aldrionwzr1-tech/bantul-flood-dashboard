<?php

namespace App\Console\Commands;

use App\Services\WfsSyncService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncWfsCommand extends Command
{
    protected $signature = 'bantul:sync-wfs
                            {--layer=all : Layer target (all, trisk_banjir, permukiman_kalurahan, stasiun_hujan, permukiman_kapanewon)}
                            {--timeout=20 : Batas waktu permintaan HTTP per layer dalam detik}
                            {--dry-run : Validasi payload WFS dan hitung diff tanpa menulis ke database/snapshot}';

    protected $description = 'Sinkronisasi 4 layer WFS GeoNode Bantul (Risiko Banjir, Permukiman Kalurahan & Kapanewon, Stasiun Hujan) ke PostgreSQL dan snapshot GeoJSON';

    public function handle(WfsSyncService $wfsService): int
    {
        $layer = (string) $this->option('layer');
        $timeout = max(1, (int) $this->option('timeout'));
        $dryRun = (bool) $this->option('dry-run');

        $lock = $wfsService->acquireLock();
        if ($lock === null) {
            $msg = 'Sinkronisasi WFS dilewati: atomic lock (bantul_wfs_sync_lock) sedang digunakan oleh proses lain.';
            $this->warn($msg);
            Log::channel('satu_data_sync')->warning('[SyncWfsCommand] '.$msg);

            return self::SUCCESS;
        }

        try {
            $result = $wfsService->syncLayers([
                'layer'   => $layer,
                'timeout' => $timeout,
                'dry_run' => $dryRun,
            ]);

            $rows = [];
            foreach ($result['layers'] as $key => $info) {
                $rows[] = [
                    $key,
                    $info['status'],
                    $info['feature_count'],
                    $info['inserted'] ?? 0,
                    $info['updated'] ?? 0,
                    $info['deleted'] ?? 0,
                    $info['duration_sec'].'s',
                    $info['error'] ?? '-',
                ];
            }

            $this->table(['Layer', 'Status', 'Fitur', 'Insert', 'Update', 'Delete', 'Durasi', 'Keterangan'], $rows);

            return $result['failed'] === 0 ? self::SUCCESS : self::FAILURE;
        } catch (Throwable $e) {
            Log::channel('satu_data_sync')->error('[SyncWfsCommand] Pengecualian fatal: '.$e->getMessage());
            $this->error('Gagal menjalankan sinkronisasi WFS: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            $wfsService->releaseLock($lock);
        }
    }
}
