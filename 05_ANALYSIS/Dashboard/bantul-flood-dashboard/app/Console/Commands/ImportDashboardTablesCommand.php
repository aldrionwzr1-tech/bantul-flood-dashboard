<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Arsipkan CSV pada 05_ANALYSIS/Dashboard/tables ke PostgreSQL.
 *
 * - dashboard_rainfall_area_estimate.csv disimpan terstruktur di legacy_idw_area_estimates.
 * - CSV lainnya disimpan apa adanya (payload JSON) di legacy_dashboard_table_rows.
 * - Setiap berkas dicatat provenance-nya (nama, SHA-256, jumlah baris, waktu impor).
 * - Idempoten berdasarkan SHA-256 sumber.
 */
class ImportDashboardTablesCommand extends Command
{
    protected $signature = 'bantul:import-dashboard-tables
                            {--dir= : Direktori CSV (default: ../tables relatif root aplikasi)}
                            {--database= : Koneksi database target}
                            {--include-idw : Sertakan arsip IDW historis (opt-in; default dilewati)}
                            {--dry-run : Validasi dan hitung tanpa menulis}';

    protected $description = 'Arsipkan CSV Dashboard/tables resmi ke PostgreSQL beserta metadata provenance (arsip IDW hanya dengan --include-idw)';

    private const IDW_FILE = 'dashboard_rainfall_area_estimate.csv';

    private const TABLE_DEFINITIONS = [
        'dashboard_annual_rainfall.csv' => ['table' => 'dashboard_annual_rainfall', 'reconstructable' => true],
        'dashboard_geospatial_layer_status.csv' => ['table' => 'dashboard_geospatial_layer_status', 'reconstructable' => false],
        'dashboard_limitations.csv' => ['table' => 'dashboard_limitations', 'reconstructable' => false],
        'dashboard_monthly_rainfall.csv' => ['table' => 'dashboard_monthly_rainfall', 'reconstructable' => true],
        'dashboard_risk_class.csv' => ['table' => 'dashboard_risk_class', 'reconstructable' => true],
        'dashboard_risk_kapanewon.csv' => ['table' => 'dashboard_risk_kapanewon', 'reconstructable' => true],
        'dashboard_settlement.csv' => ['table' => 'dashboard_settlement', 'reconstructable' => true],
        'dashboard_settlement_completeness.csv' => ['table' => 'dashboard_settlement_completeness', 'reconstructable' => true],
        'dashboard_station_summary.csv' => ['table' => 'dashboard_station_summary', 'reconstructable' => true],
    ];

    public function handle(): int
    {
        $dir = (string) ($this->option('dir') ?: base_path('../tables'));
        $connection = $this->option('database') ? (string) $this->option('database') : null;
        $isDryRun = (bool) $this->option('dry-run');

        if (! is_dir($dir)) {
            $this->error("Direktori CSV tidak ditemukan: {$dir}");

            return self::FAILURE;
        }

        $files = glob(rtrim($dir, '/\\').DIRECTORY_SEPARATOR.'*.csv') ?: [];
        if ($files === []) {
            $this->error("Tidak ada berkas CSV pada: {$dir}");

            return self::FAILURE;
        }

        $db = $connection ? DB::connection($connection) : DB::connection();
        $summary = [];
        $failed = false;

        foreach ($files as $file) {
            $name = basename($file);
            $isIdw = $name === self::IDW_FILE;
            $definition = self::TABLE_DEFINITIONS[$name] ?? null;

            if ($isIdw && ! $this->option('include-idw')) {
                $this->line("Dilewati (IDW opt-in, gunakan --include-idw): {$name}");
                continue;
            }

            if (! $isIdw && $definition === null) {
                $this->warn("Dilewati (tidak dikenal): {$name}");
                continue;
            }

            $sha = hash_file('sha256', $file);
            $exists = $db->table('legacy_dashboard_table_sources')->where('source_sha256', $sha)->exists();
            if ($exists) {
                $summary[] = [$name, 'SUDAH ADA', $sha, '-'];
                continue;
            }

            $parsed = $this->parseCsv($file);
            if ($parsed['errors'] !== []) {
                $failed = true;
                $summary[] = [$name, 'GAGAL', $sha, implode(' | ', array_slice($parsed['errors'], 0, 3))];
                continue;
            }

            $rowCount = count($parsed['rows']);
            if ($isDryRun) {
                $summary[] = [$name, 'DRY-RUN', $sha, $rowCount.' baris'];
                continue;
            }

            $now = now();
            $write = function () use ($db, $name, $sha, $parsed, $isIdw, $definition, $now, $rowCount): void {
                $db->table('legacy_dashboard_table_sources')->insert([
                    'table_name' => $isIdw ? 'dashboard_rainfall_area_estimate' : $definition['table'],
                    'source_file' => $name,
                    'source_sha256' => $sha,
                    'row_count' => $rowCount,
                    'columns' => json_encode($parsed['header'], JSON_UNESCAPED_UNICODE),
                    'reconstructable_from_operational' => $isIdw ? false : (bool) $definition['reconstructable'],
                    'classification' => 'ARCHIVE',
                    'notes' => $isIdw
                        ? 'Data IDW historis; 2025 berbeda dari fact_curah_hujan_interpolasi.'
                        : 'Ekspor dashboard lama; disimpan untuk provenance.',
                    'imported_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                foreach (array_chunk($parsed['rows'], 200) as $chunk) {
                    $payload = [];
                    foreach ($chunk as $row) {
                        if ($isIdw) {
                            $v = $row['values'];
                            $payload[] = [
                                'source_file' => $name,
                                'source_sha256' => $sha,
                                'source_row_number' => $row['row_number'],
                                'tingkat_wilayah' => strtoupper(trim((string) ($v['tingkat_wilayah'] ?? ''))),
                                'wilayah' => trim((string) ($v['wilayah'] ?? '')),
                                'kecamatan' => trim((string) ($v['kecamatan'] ?? '')) !== '' ? trim((string) $v['kecamatan']) : null,
                                'tahun' => (int) ($v['tahun'] ?? 0),
                                'curah_hujan_estimasi_mm' => (float) ($v['curah_hujan_estimasi_mm'] ?? 0),
                                'jumlah_lokasi_stasiun' => ($v['jumlah_lokasi_stasiun'] ?? '') !== '' ? (int) $v['jumlah_lokasi_stasiun'] : null,
                                'jumlah_seri_sumber' => ($v['jumlah_seri_sumber'] ?? '') !== '' ? (int) $v['jumlah_seri_sumber'] : null,
                                'jarak_stasiun_terdekat_km' => ($v['jarak_stasiun_terdekat_km'] ?? '') !== '' ? (float) $v['jarak_stasiun_terdekat_km'] : null,
                                'metode_estimasi' => $v['metode_estimasi'] ?? null,
                                'metode_geometri_wilayah' => $v['metode_geometri_wilayah'] ?? null,
                                'status_estimasi' => $v['status_estimasi'] ?? null,
                                'raw_payload' => json_encode($v, JSON_UNESCAPED_UNICODE),
                                'imported_at' => $now,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ];
                        } else {
                            $payload[] = [
                                'source_sha256' => $sha,
                                'source_row_number' => $row['row_number'],
                                'payload' => json_encode($row['values'], JSON_UNESCAPED_UNICODE),
                                'imported_at' => $now,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ];
                        }
                    }

                    $db->table($isIdw ? 'legacy_idw_area_estimates' : 'legacy_dashboard_table_rows')->insert($payload);
                }
            };

            try {
                $connection ? $db->transaction($write) : DB::transaction($write);
                $summary[] = [$name, 'TERARSIP', $sha, $rowCount.' baris'];
            } catch (\Throwable $e) {
                $failed = true;
                $summary[] = [$name, 'GAGAL', $sha, $e->getMessage()];
            }
        }

        $this->table(['Berkas', 'Status', 'SHA-256', 'Keterangan'], $summary);

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return array{header: array<int, string>, rows: array<int, array{row_number: int, values: array<string, string>}>, errors: array<int, string>}
     */
    private function parseCsv(string $file): array
    {
        $handle = fopen($file, 'r');
        if ($handle === false) {
            return ['header' => [], 'rows' => [], 'errors' => ['Berkas tidak dapat dibuka.']];
        }

        $header = fgetcsv($handle, 0, ',', '"', '\\');
        if (! is_array($header)) {
            fclose($handle);

            return ['header' => [], 'rows' => [], 'errors' => ['Header CSV tidak terbaca.']];
        }
        $header = array_map(static fn ($h): string => trim((string) $h), $header);

        if ($file === self::IDW_FILE || str_ends_with($file, self::IDW_FILE)) {
            foreach (['tingkat_wilayah', 'wilayah', 'tahun', 'curah_hujan_estimasi_mm'] as $required) {
                if (! in_array($required, $header, true)) {
                    fclose($handle);

                    return ['header' => $header, 'rows' => [], 'errors' => ["Kolom wajib '{$required}' tidak ditemukan."]];
                }
            }
        }

        $rows = [];
        $errors = [];
        $line = 1;
        while (($data = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
            $line++;
            if ($data === [null]) {
                continue;
            }
            if (count($data) !== count($header)) {
                $errors[] = "Baris {$line}: jumlah kolom ".count($data).' != '.count($header).'.';
                continue;
            }
            $rows[] = ['row_number' => $line, 'values' => array_combine($header, $data)];
        }
        fclose($handle);

        return ['header' => $header, 'rows' => $rows, 'errors' => $errors];
    }
}
