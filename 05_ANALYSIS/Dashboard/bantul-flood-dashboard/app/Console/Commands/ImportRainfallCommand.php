<?php

namespace App\Console\Commands;

use App\Models\FactCurahHujan;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class ImportRainfallCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'bantul:import-rainfall
                            {--database= : Koneksi database target (misal: pgsql atau default)}
                            {--batch-size=100 : Ukuran batch untuk proses upsert}
                            {--dry-run : Uji pembacaan dan validasi tanpa menulis ke database}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Import 22 snapshot JSON curah hujan historis lokal ke tabel database (PostgreSQL fact_curah_hujan)';

    /**
     * Pemetaan nama bulan bahasa Indonesia ke nomor bulan (1-12).
     */
    protected const MONTH_MAP = [
        'januari'   => 1,
        'februari'  => 2,
        'maret'     => 3,
        'april'     => 4,
        'mei'       => 5,
        'juni'      => 6,
        'juli'      => 7,
        'agustus'   => 8,
        'september' => 9,
        'oktober'   => 10,
        'november'  => 11,
        'desember'  => 12,
    ];

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $startTime = microtime(true);
        $isDryRun = (bool) $this->option('dry-run');
        $batchSize = max(10, (int) $this->option('batch-size'));
        $targetConnection = $this->option('database') ?: config('database.default');

        $this->info('================================================================');
        $this->info('  Bantul Flood Intelligence — Import Data Curah Hujan Lokal');
        $this->info("  Target Database Connection : {$targetConnection}");
        if ($isDryRun) {
            $this->warn('  MODE: DRY-RUN — Hanya validasi & parsing, tanpa menulis ke database.');
        }
        $this->info('================================================================');

        $jsonDir = (string) config('bantul.rainfall_json_dir', storage_path('app/rainfall_api_json'));
        if (! is_dir($jsonDir)) {
            $this->error("Direktori snapshot tidak ditemukan: {$jsonDir}");
            return self::FAILURE;
        }

        $files = glob($jsonDir.DIRECTORY_SEPARATOR.'*.json');
        if (empty($files)) {
            $this->error("Tidak ditemukan berkas snapshot JSON pada direktori: {$jsonDir}");
            return self::FAILURE;
        }

        $this->info(sprintf('Ditemukan %d berkas snapshot JSON lokal. Memulai proses parsing...', count($files)));
        $this->newLine();

        $allRecords = [];
        $summaryTable = [];
        $totalParsed = 0;
        $totalNullCount = 0;
        $totalNumericCount = 0;
        $fileErrors = 0;

        $bar = $this->output->createProgressBar(count($files));
        $bar->start();

        foreach ($files as $filePath) {
            $filename = basename($filePath);
            $parsed = $this->parseSnapshotFile($filePath);

            if (! $parsed['success']) {
                $fileErrors++;
                $summaryTable[] = [
                    $filename,
                    '-',
                    '-',
                    0,
                    0,
                    0,
                    '<fg=red>ERROR: '.$parsed['error'].'</>',
                ];
                $bar->advance();
                continue;
            }

            $allRecords = array_merge($allRecords, $parsed['records']);
            $totalParsed += count($parsed['records']);
            $totalNullCount += $parsed['null_count'];
            $totalNumericCount += $parsed['numeric_count'];

            $summaryTable[] = [
                $filename,
                $parsed['id_data'],
                substr($parsed['nama_stasiun'], 0, 32),
                count($parsed['records']),
                $parsed['numeric_count'],
                $parsed['null_count'],
                '<info>VALID</info>',
            ];

            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);

        $this->table(
            ['Berkas', 'ID Data', 'Nama Indikator', 'Total Baris', 'Numerik', 'Null/NA', 'Status'],
            $summaryTable
        );
        $this->newLine();

        $this->info(sprintf(
            'Hasil Parsing: %d berkas valid | %d gagal | Total observasi: %d baris (%d terisi, %d null riil)',
            count($files) - $fileErrors,
            $fileErrors,
            $totalParsed,
            $totalNumericCount,
            $totalNullCount
        ));

        if ($fileErrors > 0 && empty($allRecords)) {
            $this->error('Seluruh berkas gagal diproses. Operasi dibatalkan.');
            return self::FAILURE;
        }

        // Mode DRY-RUN berhenti di sini setelah validasi
        if ($isDryRun) {
            $duration = round(microtime(true) - $startTime, 2);
            $this->info("[DRY-RUN] Verifikasi tuntas. %d data siap diimpor ke database ({$duration} detik).");
            return self::SUCCESS;
        }

        // Eksekusi Batch Upsert dengan Transaksi
        $this->info("Menulis {$totalParsed} record ke tabel fact_curah_hujan (koneksi: {$targetConnection})...");

        try {
            $db = DB::connection($targetConnection);
            $chunks = array_chunk($allRecords, $batchSize);
            $insertedCount = 0;

            $db->transaction(function () use ($targetConnection, $chunks, &$insertedCount) {
                foreach ($chunks as $chunk) {
                    FactCurahHujan::on($targetConnection)->upsert(
                        $chunk,
                        ['id_data', 'tahun', 'bulan'],
                        [
                            'nama_indikator',
                            'jenis_periode',
                            'curah_hujan_mm',
                            'value_raw',
                            'status_data',
                            'updated_at',
                        ]
                    );
                    $insertedCount += count($chunk);
                }
            });

            $duration = round(microtime(true) - $startTime, 2);
            $this->info(sprintf(
                '✓ Sukses mengimpor %d record ke tabel fact_curah_hujan dalam %.2f detik.',
                $insertedCount,
                $duration
            ));

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Gagal menulis data ke database: '.$e->getMessage());
            return self::FAILURE;
        }
    }

    /**
     * Membaca dan memvalidasi satu berkas snapshot JSON curah hujan.
     *
     * @return array{success: bool, id_data?: string, nama_stasiun?: string, records?: array, null_count?: int, numeric_count?: int, error?: string}
     */
    protected function parseSnapshotFile(string $filePath): array
    {
        $content = @file_get_contents($filePath);
        if ($content === false) {
            return ['success' => false, 'error' => 'Gagal membaca isi file.'];
        }

        try {
            $json = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            return ['success' => false, 'error' => 'Format JSON tidak valid: '.$e->getMessage()];
        }

        if (! is_array($json) || ($json['status'] ?? '') !== 'success') {
            return ['success' => false, 'error' => 'Status respons JSON bukan "success".'];
        }

        $results = $json['data']['result'] ?? null;
        if (! is_array($results) || empty($results)) {
            return ['success' => false, 'error' => 'Array data.result kosong atau tidak valid.'];
        }

        $records = [];
        $nullCount = 0;
        $numericCount = 0;
        $primaryIdData = $results[0]['id_data'] ?? 'UNKNOWN';
        $primaryNama = $results[0]['nama_data'] ?? 'UNKNOWN';
        $now = now()->toDateTimeString();

        foreach ($results as $item) {
            if (! is_array($item)) {
                continue;
            }

            $idData = (string) ($item['id_data'] ?? $primaryIdData);
            $namaData = (string) ($item['nama_data'] ?? $primaryNama);
            $values = $item['value'] ?? [];

            if (! is_array($values)) {
                continue;
            }

            // Tentukan apakah periode tahunan atau bulanan
            // Bulan: 0 = Tahunan, 1..12 = Bulanan (Januari - Desember)
            $cleanName = strtolower(trim($namaData));
            $bulan = self::MONTH_MAP[$cleanName] ?? 0;
            $jenisPeriode = $bulan > 0 ? 'BULANAN' : 'TAHUNAN';

            foreach ($values as $valItem) {
                if (! is_array($valItem)) {
                    continue;
                }

                $yearRaw = $valItem['year'] ?? null;
                if (! is_numeric($yearRaw)) {
                    continue;
                }

                $year = (int) $yearRaw;
                if ($year < 2000 || $year > 2099) {
                    continue;
                }

                $valueRaw = isset($valItem['value']) ? (string) $valItem['value'] : null;
                $statusData = isset($valItem['status']) ? (string) $valItem['status'] : null;
                $numericVal = $this->parseNumericValue($valueRaw);

                if ($numericVal === null) {
                    $nullCount++;
                } else {
                    $numericCount++;
                }

                $records[] = [
                    'station_id'     => null, // Diisi relasi jika stasiun terpetakan
                    'id_data'        => $idData,
                    'nama_indikator' => $namaData,
                    'tahun'          => $year,
                    'bulan'          => $bulan,
                    'jenis_periode'  => $jenisPeriode,
                    'curah_hujan_mm' => $numericVal,
                    'value_raw'      => $valueRaw,
                    'status_data'    => $statusData,
                    'created_at'     => $now,
                    'updated_at'     => $now,
                ];
            }
        }

        return [
            'success'       => true,
            'id_data'       => $primaryIdData,
            'nama_stasiun'  => $primaryNama,
            'records'       => $records,
            'null_count'    => $nullCount,
            'numeric_count' => $numericCount,
        ];
    }

    /**
     * Konversi nilai string (format Indonesia) ke float standar atau null.
     */
    protected function parseNumericValue(?string $val): ?float
    {
        if ($val === null || trim($val) === '') {
            return null;
        }

        $trimmed = strtolower(trim($val));
        if (in_array($trimmed, ['n/a', 'na', 'tidakada', 'tidak ada', '-', 'null'], true)) {
            return null;
        }

        // Format angka Indonesia: '1.537,00' -> '1537.00'
        $cleaned = str_replace('.', '', $trimmed);
        $cleaned = str_replace(',', '.', $cleaned);

        return is_numeric($cleaned) ? (float) $cleaned : null;
    }
}
