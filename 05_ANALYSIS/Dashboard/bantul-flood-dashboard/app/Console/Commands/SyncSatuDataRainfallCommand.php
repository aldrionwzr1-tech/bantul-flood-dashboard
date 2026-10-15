<?php

namespace App\Console\Commands;

use App\Services\RainfallDataService;
use Illuminate\Console\Command;

class SyncSatuDataRainfallCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'bantul:sync-rainfall
                            {--timeout=15 : Batas waktu permintaan HTTP per indikator dalam detik}
                            {--delay=100 : Jeda antar pemanggilan endpoint dalam milidetik (mencegah rate-limiting)}
                            {--force : Paksa sinkronisasi ulang dan invalidasi cache}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sinkronisasi 22 dataset curah hujan historis (2021–2025) dari REST API Satu Data Bantul (data.bantulkab.go.id)';

    /**
     * Execute the console command.
     */
    public function handle(RainfallDataService $service): int
    {
        $this->info('================================================================');
        $this->info('  Bantul Flood Intelligence — Sinkronisasi Curah Hujan Historis');
        $this->info('  Sumber API: data.bantulkab.go.id (22 Dataset: 2021–2025)');
        $this->info('================================================================');

        $timeout = (int) $this->option('timeout');
        $delayMs = (int) $this->option('delay');
        $force = (bool) $this->option('force');

        $bar = null;

        $result = $service->syncFromApi([
            'timeout' => $timeout,
            'delay_ms' => $delayMs,
            'force' => $force,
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

        $rows = [];
        foreach ($result['details'] as $item) {
            $statusFormatted = $item['status'] === 'SUCCESS' ? '<info>BERHASIL</info>' : '<comment>SNAPSHOT_DIPERTAHANKAN</comment>';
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
        $this->info(sprintf(
            'Ringkasan: Total %d | Berhasil disinkronkan: %d | Mempertahankan snapshot: %d | Waktu eksekusi: %.2f detik',
            $result['total_indicators'],
            $result['synced_count'],
            $result['failed_count'],
            $result['duration_sec']
        ));

        if ($result['failed_count'] > 0) {
            $this->warn('Perhatian: Terdapat endpoint yang tidak dapat dihubungi atau mengembalikan respons tidak valid. Data snapshot sebelumnya tetap dipertahankan dengan aman.');
        } else {
            $this->info('Sinkronisasi tuntas 100%. Cache statistik analitik curah hujan telah di-refresh.');
        }

        return $result['synced_count'] > 0 ? self::SUCCESS : self::FAILURE;
    }
}
