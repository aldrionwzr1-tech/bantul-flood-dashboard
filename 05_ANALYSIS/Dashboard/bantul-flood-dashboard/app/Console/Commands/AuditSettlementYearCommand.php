<?php

namespace App\Console\Commands;

use App\Services\VulnerableSettlementService;
use Illuminate\Console\Command;

/**
 * Audit read-only konsistensi data permukiman rawan antara grain Kalurahan dan Kapanewon.
 */
class AuditSettlementYearCommand extends Command
{
    protected $signature = 'bantul:audit-settlement-year
                            {year=2024 : Tahun yang diaudit}
                            {--json : Keluarkan hasil sebagai JSON}';

    protected $description = 'Audit konsistensi nilai permukiman rawan Kalurahan vs Kapanewon per tahun (read-only)';

    public function handle(VulnerableSettlementService $service): int
    {
        $year = (int) $this->argument('year');
        $audit = $service->auditSettlementYear($year);

        if ($this->option('json')) {
            $this->line((string) json_encode($audit, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }

        $this->info("Audit Permukiman Rawan Tahun {$year} (read-only)");
        $this->table(
            ['Kapanewon', 'Nilai Kapanewon', 'Kalurahan', 'NULL', 'Kosong', 'Nol', 'Nilai', 'Jumlah', 'Klasifikasi'],
            array_map(static function (array $row): array {
                $raw = $row['kapanewon_raw'];
                return [
                    $row['kapanewon'],
                    ($raw === null || $raw === '') ? 'tidak tersedia' : $raw,
                    $row['kalurahan_count'],
                    $row['kalurahan_null'],
                    $row['kalurahan_empty'],
                    $row['kalurahan_zero'],
                    $row['kalurahan_value'],
                    $row['kalurahan_sum'],
                    $row['classification'],
                ];
            }, $audit['rows'])
        );
        $this->line('Ringkasan: '.json_encode($audit['summary']));

        return self::SUCCESS;
    }
}
