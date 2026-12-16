<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Import riwayat estimasi IDW ke fact_curah_hujan_interpolasi.
 *
 * Sumber utama: tabel arsip PostgreSQL `legacy_idw_area_estimates`
 * (diisi oleh bantul:import-dashboard-tables). Opsi --file tetap tersedia
 * untuk mode legacy/manual tanpa menjadi dependensi default.
 *
 * Sifat:
 * - Hanya tahun dalam rentang yang diminta (default 2021–2024) yang diproses.
 * - Tidak pernah menimpa baris yang sudah ada (termasuk 2025).
 * - Transaksional dan idempotent.
 */
class ImportIdwHistoryCommand extends Command
{
    protected $signature = 'bantul:import-idw-history
                            {--file= : (Legacy) Baca langsung dari CSV; tanpa opsi ini data dibaca dari legacy_idw_area_estimates}
                            {--source-sha= : Batasi ke satu versi arsip berdasarkan SHA-256 sumber}
                            {--from-year=2021 : Tahun awal (inklusif)}
                            {--to-year=2024 : Tahun akhir (inklusif)}
                            {--database= : Koneksi database target (mis. pgsql)}
                            {--dry-run : Validasi dan hitung tanpa menulis ke database}';

    protected $description = 'Import riwayat estimasi IDW dari arsip PostgreSQL (atau CSV legacy) ke fact_curah_hujan_interpolasi';

    private const REQUIRED_COLUMNS = [
        'tingkat_wilayah',
        'wilayah',
        'tahun',
        'curah_hujan_estimasi_mm',
        'jumlah_lokasi_stasiun',
        'jarak_stasiun_terdekat_km',
        'metode_estimasi',
        'status_estimasi',
    ];

    public function handle(): int
    {
        $file = (string) $this->option('file');
        $fromYear = (int) $this->option('from-year');
        $toYear = (int) $this->option('to-year');
        $isDryRun = (bool) $this->option('dry-run');
        $connectionName = $this->option('database');
        $sourceSha = trim((string) $this->option('source-sha'));

        if ($fromYear > $toYear) {
            $this->error("Rentang tahun tidak valid: {$fromYear} > {$toYear}");

            return self::FAILURE;
        }

        $db = $connectionName ? DB::connection((string) $connectionName) : DB::connection();

        if ($file !== '') {
            $this->warn('MODE LEGACY: membaca CSV langsung. Sumber default kini arsip PostgreSQL.');

            if (! is_file($file)) {
                $this->error("Berkas CSV tidak ditemukan: {$file}");

                return self::FAILURE;
            }

            $parsed = $this->parseCsv($file, $fromYear, $toYear);
            $sourceLabel = "CSV legacy ({$file})";
        } else {
            $parsed = $this->loadFromArchive($db, $fromYear, $toYear, $sourceSha !== '' ? $sourceSha : null);
            $sourceLabel = 'Arsip PostgreSQL (legacy_idw_area_estimates)'
                .($sourceSha !== '' ? " SHA {$sourceSha}" : '');
        }

        if ($parsed['errors'] !== []) {
            foreach (array_slice($parsed['errors'], 0, 20) as $error) {
                $this->error($error);
            }
            $this->error('Import dibatalkan: '.count($parsed['errors']).' baris tidak valid.');

            return self::FAILURE;
        }

        $rows = $parsed['rows'];
        if ($rows === []) {
            $this->warn("Tidak ada baris pada rentang {$fromYear}–{$toYear}.");

            return self::SUCCESS;
        }

        $existing = $db->table('fact_curah_hujan_interpolasi')
            ->whereIn('tahun', range($fromYear, $toYear))
            ->get(['tingkat_wilayah', 'wilayah', 'tahun'])
            ->keyBy(fn ($r): string => $this->rowKey((string) $r->tingkat_wilayah, (string) $r->wilayah, (int) $r->tahun));

        $toInsert = [];
        $skipped = 0;
        foreach ($rows as $key => $row) {
            if ($existing->has($key)) {
                $skipped++;
                continue;
            }
            $toInsert[] = $row;
        }

        $this->info('============================================================');
        $this->info('  Import Riwayat IDW  '.$fromYear.'–'.$toYear);
        $this->info('  Sumber : '.$sourceLabel);
        $this->info('  Baris valid: '.count($rows).' | Akan diinsert: '.count($toInsert).' | Sudah ada (dilewati): '.$skipped);
        $this->info('  Tahun di luar rentang (diabaikan): '.$parsed['out_of_range']);

        if ($isDryRun) {
            $this->warn('  MODE DRY-RUN: tidak ada data yang ditulis.');
            $this->info('============================================================');

            return self::SUCCESS;
        }

        $now = now();
        foreach ($toInsert as &$row) {
            $row['created_at'] = $now;
            $row['updated_at'] = $now;
        }
        unset($row);

        $db->transaction(function () use ($db, $toInsert): void {
            foreach (array_chunk($toInsert, 200) as $chunk) {
                $db->table('fact_curah_hujan_interpolasi')->insert($chunk);
            }
        });

        $this->info('  BERHASIL: '.count($toInsert).' baris diinsert dalam satu transaksi.');
        $this->info('============================================================');

        return self::SUCCESS;
    }

    /**
     * Baca dari arsip legacy_idw_area_estimates. Bila ada beberapa versi,
     * baris terbaru per (tingkat, wilayah, tahun) yang dipakai.
     *
     * @return array{rows: array<string, array<string, mixed>>, errors: array<int, string>, out_of_range: int}
     */
    private function loadFromArchive($db, int $fromYear, int $toYear, ?string $sourceSha): array
    {
        $totalRows = (int) $db->table('legacy_idw_area_estimates')->count();
        if ($totalRows === 0) {
            return [
                'rows' => [],
                'errors' => ['Arsip IDW belum tersedia. Jalankan bantul:import-dashboard-tables terlebih dahulu.'],
                'out_of_range' => 0,
            ];
        }

        $query = $db->table('legacy_idw_area_estimates')->orderByDesc('imported_at')->orderByDesc('id');
        if ($sourceSha !== null) {
            $query->where('source_sha256', $sourceSha);
        }
        $records = $query->get();

        $rows = [];
        $errors = [];
        $outOfRange = 0;

        foreach ($records as $record) {
            $tahun = (int) $record->tahun;
            if ($tahun < $fromYear || $tahun > $toYear) {
                $outOfRange++;
                continue;
            }

            $level = strtoupper((string) $record->tingkat_wilayah);
            $wilayah = (string) $record->wilayah;
            if (! in_array($level, ['KALURAHAN', 'KAPANEWON'], true) || $wilayah === '') {
                $errors[] = "Arsip baris {$record->source_row_number}: tingkat_wilayah/wilayah tidak valid.";
                continue;
            }
            if (! is_numeric($record->curah_hujan_estimasi_mm) || ! is_numeric($record->jumlah_lokasi_stasiun)) {
                $errors[] = "Arsip baris {$record->source_row_number}: nilai curah hujan atau jumlah stasiun bukan angka.";
                continue;
            }

            $key = $this->rowKey($level, $wilayah, $tahun);
            if (isset($rows[$key])) {
                continue; // versi terbaru sudah dipakai
            }

            $rows[$key] = [
                'tingkat_wilayah' => $level,
                'wilayah' => $wilayah,
                'kecamatan' => $record->kecamatan !== null && $record->kecamatan !== '' ? (string) $record->kecamatan : null,
                'tahun' => $tahun,
                'curah_hujan_estimasi_mm' => round((float) $record->curah_hujan_estimasi_mm, 2),
                'jarak_stasiun_terdekat_km' => $record->jarak_stasiun_terdekat_km !== null
                    ? round((float) $record->jarak_stasiun_terdekat_km, 2)
                    : null,
                'jumlah_stasiun_pengamat' => (int) $record->jumlah_lokasi_stasiun,
                'metode_estimasi' => $record->metode_estimasi !== null && $record->metode_estimasi !== ''
                    ? (string) $record->metode_estimasi
                    : 'IDW_POWER_2_TITIK_REPRESENTATIF',
                'status_estimasi' => $record->status_estimasi !== null && $record->status_estimasi !== ''
                    ? (string) $record->status_estimasi
                    : 'ESTIMASI_SPASIAL_TIDAK_RESMI',
                'generated_at' => null,
            ];
        }

        return ['rows' => $rows, 'errors' => $errors, 'out_of_range' => $outOfRange];
    }

    /**
     * @return array{rows: array<string, array<string, mixed>>, errors: array<int, string>, out_of_range: int}
     */
    private function parseCsv(string $file, int $fromYear, int $toYear): array
    {
        $handle = fopen($file, 'r');
        if ($handle === false) {
            return ['rows' => [], 'errors' => ["Gagal membuka berkas: {$file}"], 'out_of_range' => 0];
        }

        $header = fgetcsv($handle, 0, ',', '"', '\\');
        if (! is_array($header)) {
            fclose($handle);

            return ['rows' => [], 'errors' => ['Header CSV tidak terbaca.'], 'out_of_range' => 0];
        }
        $header = array_map(static fn ($h): string => trim((string) $h), $header);

        $missing = array_diff(self::REQUIRED_COLUMNS, $header);
        if ($missing !== []) {
            fclose($handle);

            return ['rows' => [], 'errors' => ['Kolom wajib tidak ditemukan: '.implode(', ', $missing)], 'out_of_range' => 0];
        }

        $rows = [];
        $errors = [];
        $outOfRange = 0;
        $lineNo = 1;

        while (($data = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
            $lineNo++;
            if ($data === [null] || count($data) !== count($header)) {
                $errors[] = "Baris {$lineNo}: jumlah kolom tidak sesuai header.";

                continue;
            }
            $record = array_combine($header, array_map(static fn ($v) => trim((string) $v), $data));

            $tahun = (int) $record['tahun'];
            if ($tahun < $fromYear || $tahun > $toYear) {
                $outOfRange++;

                continue;
            }

            $level = strtoupper($record['tingkat_wilayah']);
            $wilayah = $record['wilayah'];
            if (! in_array($level, ['KALURAHAN', 'KAPANEWON'], true) || $wilayah === '') {
                $errors[] = "Baris {$lineNo}: tingkat_wilayah/wilayah tidak valid.";

                continue;
            }
            if (! is_numeric($record['curah_hujan_estimasi_mm']) || ! is_numeric($record['jumlah_lokasi_stasiun'])) {
                $errors[] = "Baris {$lineNo}: nilai curah hujan atau jumlah stasiun bukan angka.";

                continue;
            }

            $key = $this->rowKey($level, $wilayah, $tahun);
            $row = [
                'tingkat_wilayah' => $level,
                'wilayah' => $wilayah,
                'kecamatan' => ($record['kecamatan'] ?? '') !== '' ? $record['kecamatan'] : null,
                'tahun' => $tahun,
                'curah_hujan_estimasi_mm' => round((float) $record['curah_hujan_estimasi_mm'], 2),
                'jarak_stasiun_terdekat_km' => is_numeric($record['jarak_stasiun_terdekat_km'])
                    ? round((float) $record['jarak_stasiun_terdekat_km'], 2)
                    : null,
                'jumlah_stasiun_pengamat' => (int) $record['jumlah_lokasi_stasiun'],
                'metode_estimasi' => $record['metode_estimasi'] !== '' ? $record['metode_estimasi'] : 'IDW_POWER_2_TITIK_REPRESENTATIF',
                'status_estimasi' => $record['status_estimasi'] !== '' ? $record['status_estimasi'] : 'ESTIMASI_SPASIAL_TIDAK_RESMI',
                'generated_at' => null,
            ];

            if (isset($rows[$key])) {
                // Duplikat identik boleh; duplikat dengan nilai berbeda membatalkan import.
                if ($rows[$key]['curah_hujan_estimasi_mm'] !== $row['curah_hujan_estimasi_mm']
                    || $rows[$key]['jumlah_stasiun_pengamat'] !== $row['jumlah_stasiun_pengamat']) {
                    $errors[] = "Baris {$lineNo}: duplikat kunci {$key} dengan nilai berbeda.";
                }

                continue;
            }

            $rows[$key] = $row;
        }

        fclose($handle);

        return ['rows' => $rows, 'errors' => $errors, 'out_of_range' => $outOfRange];
    }

    private function rowKey(string $level, string $wilayah, int $tahun): string
    {
        return strtoupper($level).'|'.strtolower(trim($wilayah)).'|'.$tahun;
    }
}
