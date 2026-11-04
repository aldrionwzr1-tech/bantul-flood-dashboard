<?php

namespace App\Console\Commands;

use App\Services\RainfallInterpolationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class InterpolateRainfallCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'bantul:interpolate-rainfall
                            {--year= : Tahun referensi curah hujan (opsional, default: tahun data valid terbaru)}
                            {--force : Paksa kalkulasi ulang tanpa memeriksa cache}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Menghitung estimasi spasial curah hujan wilayah (IDW Power 2) untuk 75 Kalurahan dan 17 Kapanewon';

    /**
     * Execute the console command.
     */
    public function handle(RainfallInterpolationService $service): int
    {
        $yearOpt = $this->option('year');
        $targetYear = $yearOpt !== null && is_numeric($yearOpt) ? (int) $yearOpt : null;

        $this->info('================================================================');
        $this->info('  Bantul Flood Intelligence — Interpolasi Spasial Curah Hujan');
        $this->info('  Metode: Inverse Distance Weighting (IDW Power 2)');
        $this->info('  Target: 75 Kalurahan & 17 Kapanewon Kabupaten Bantul');
        if ($targetYear !== null) {
            $this->info("  Tahun Referensi: {$targetYear}");
        } else {
            $this->info('  Tahun Referensi: Otomatis (tahun observasi valid terbaru)');
        }
        $this->info('================================================================');

        $result = $service->generateInterpolation($targetYear);

        if (! $result['success']) {
            $this->error("Kalkulasi IDW Gagal: {$result['message']}");

            return self::FAILURE;
        }

        $this->table(
            ['Metrik', 'Nilai'],
            [
                ['Status', 'BERHASIL (Estimasi Spasial Tidak Resmi)'],
                ['Tahun Referensi', (string) $result['year']],
                ['Jumlah Stasiun Pengamat Digunakan', (string) $result['station_count']],
                ['Jumlah Fitur Kalurahan Terinterpolasi', (string) $result['kalurahan_count']],
                ['Jumlah Fitur Kapanewon Terinterpolasi', (string) $result['kapanewon_count']],
                ['Waktu Pembuatan (UTC/ISO)', $result['generated_at']],
                ['File Estimasi Wilayah', 'storage/app/geospatial/rainfall_area_estimates.json'],
                ['File Layer Spasial Kalurahan', 'storage/app/geospatial/rainfall_kalurahan.geojson'],
            ]
        );

        $this->info('Interpolasi spasial curah hujan berhasil diperbarui.');
        $this->comment('Catatan Transparansi: Hasil merupakan estimasi spasial IDW pemodelan sekunder, bukan observasi stasiun cuaca resmi.');

        return self::SUCCESS;
    }
}

