<?php

namespace App\Console\Commands;

use App\Services\PortalRainfallImportService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Ambil data portal curah hujan untuk indikator tertentu.
 * Tidak pernah menimpa fact_curah_hujan; data disimpan di tabel portal terpisah.
 *
 * Opsi --json menghasilkan laporan analisis ke stdout dan TIDAK PERNAH menyimpan
 * HTML, hasil parsing, maupun laporan ke file/database (implisit dry-run).
 */
class FetchPortalRainfallCommand extends Command
{
    protected $signature = 'bantul:fetch-portal-rainfall
                            {--indicator=* : ID indikator (boleh berulang)}
                            {--all : Seluruh indikator terdaftar}
                            {--dry-run : Fetch & parse tanpa menyimpan}
                            {--json : Keluarkan hasil analisis JSON ke stdout (tanpa menyimpan)}
                            {--database= : Koneksi database target}';

    protected $description = 'Ambil data portal curah hujan, kalibrasi terhadap data resmi, dan simpan ke tabel portal terpisah';

    public function handle(PortalRainfallImportService $service): int
    {
        $ids = array_values(array_filter(
            (array) $this->option('indicator'),
            static fn ($v): bool => (string) $v !== ''
        ));
        $all = (bool) $this->option('all');
        $jsonMode = (bool) $this->option('json');

        if ($all && $ids !== []) {
            return $this->abortWithMessage('Gunakan salah satu: --indicator atau --all.', $jsonMode);
        }
        if (! $all && $ids === []) {
            return $this->abortWithMessage('Tentukan --indicator=<id> atau --all.', $jsonMode);
        }

        $registry = $this->indicatorRegistry();
        if ($all) {
            $ids = array_keys($registry);
        }

        // Mode JSON tidak pernah menulis: selalu dry-run.
        $dryRun = (bool) $this->option('dry-run') || $jsonMode;
        $connection = $this->option('database') ? (string) $this->option('database') : null;
        $delayMs = max(0, (int) config('bantul.portal_rainfall_delay_ms', 750));

        $rows = [];
        $results = [];
        $failed = 0;
        $jsonProblems = 0;

        foreach ($ids as $index => $id) {
            if (! isset($registry[$id])) {
                $failed++;
                if ($jsonMode) {
                    $jsonProblems++;
                    $results[] = $this->jsonResult($id, null, [
                        'parser_status' => 'UNKNOWN_INDICATOR',
                        'failure_reason' => 'Tidak ada pada registry konfigurasi',
                    ]);
                } else {
                    $rows[] = [$id, 'TIDAK DIKENAL', '-', 0, '-', 'Tidak ada pada registry konfigurasi'];
                }
                continue;
            }

            if ($delayMs > 0 && $index > 0) {
                usleep($delayMs * 1000);
            }

            try {
                $res = $service->fetchAndStore($id, $registry[$id], $dryRun, $connection);

                if ($jsonMode) {
                    $jsonRes = $this->jsonResult($id, $registry[$id], $res);
                    $results[] = $jsonRes;
                    if ($jsonRes['parser_status'] !== 'VALID'
                        || $jsonRes['calibration_status'] !== 'PASS'
                        || $jsonRes['http_status'] !== 200) {
                        $jsonProblems++;
                    }
                    continue;
                }

                $status = (string) ($res['status'] ?? '-');
                $calibration = (string) ($res['calibration'] ?? '-');
                $rows[] = [
                    $id,
                    $status,
                    $calibration,
                    (int) ($res['values_stored'] ?? 0),
                    substr((string) ($res['html_sha256'] ?? '-'), 0, 12),
                    (string) ($res['error'] ?? '')
                ];

                if (in_array($status, ['FETCH_FAILED', 'ERROR'], true)
                    || str_starts_with($status, 'STORED_CALIBRATION_')
                    || $calibration === 'INSUFFICIENT') {
                    $failed++;
                }
            } catch (Throwable $e) {
                if ($jsonMode) {
                    $jsonProblems++;
                    $results[] = $this->jsonResult($id, $registry[$id], [
                        'parser_status' => 'ERROR',
                        'failure_reason' => $e->getMessage(),
                    ]);
                } else {
                    $failed++;
                    $rows[] = [$id, 'ERROR', '-', 0, '-', $e->getMessage()];
                }
            }
        }

        if ($jsonMode) {
            $pass = count(array_filter(
                $results,
                static fn (array $r): bool => ($r['parser_status'] ?? '') === 'VALID'
                    && ($r['calibration_status'] ?? '') === 'PASS'
            ));
            $fetchFailed = count(array_filter(
                $results,
                static fn (array $r): bool => in_array($r['parser_status'] ?? '', ['FETCH_FAILED', 'ERROR'], true)
                    || ($r['http_status'] ?? null) === null
            ));

            $this->line((string) json_encode([
                'generated_at' => now()->toIso8601String(),
                'mode' => 'json',
                'dry_run' => true,
                'persisted' => false,
                'total' => count($results),
                'results' => $results,
                'summary' => [
                    'pass' => $pass,
                    'fail' => count($results) - $pass,
                    'fetch_failed' => $fetchFailed,
                ],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return $jsonProblems === 0 ? self::SUCCESS : self::FAILURE;
        }

        $this->table(['Indikator', 'Status', 'Kalibrasi', 'Nilai disimpan', 'SHA HTML', 'Keterangan'], $rows);
        $this->line('Total diproses: '.count($rows).' | Gagal/perlu perhatian: '.$failed);

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Bentuk hasil JSON yang konsisten untuk setiap indikator.
     *
     * @return array<string, mixed>
     */
    private function jsonResult(string $idData, ?string $instansiCode, array $res): array
    {
        return [
            'id_data' => $idData,
            'instansi_code' => $instansiCode,
            'http_status' => $res['http_status'] ?? null,
            'parser_status' => $res['parser_status'] ?? ($res['structure'] ?? 'UNKNOWN'),
            'years' => array_values($res['years'] ?? []),
            'numeric_values' => (int) ($res['numeric_values'] ?? 0),
            'missing_values' => (int) ($res['missing_values'] ?? 0),
            'valid_months' => (int) ($res['valid_months'] ?? 0),
            'calibration_status' => $res['calibration'] ?? null,
            'calibration_detail' => $res['calibration_detail'] ?? null,
            'failure_reason' => $res['failure_reason'] ?? $res['error'] ?? null,
        ];
    }

    private function abortWithMessage(string $message, bool $jsonMode): int
    {
        if ($jsonMode) {
            $this->line((string) json_encode([
                'generated_at' => now()->toIso8601String(),
                'mode' => 'json',
                'dry_run' => true,
                'persisted' => false,
                'error' => $message,
                'total' => 0,
                'results' => [],
                'summary' => ['pass' => 0, 'fail' => 0, 'fetch_failed' => 0],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        } else {
            $this->error($message);
        }

        return self::FAILURE;
    }

    /**
     * @return array<string, string>
     */
    private function indicatorRegistry(): array
    {
        $map = [];
        foreach (config('bantul.rainfall_indicators', []) as $group) {
            $instansi = (string) ($group['instansi_code'] ?? '');
            foreach ($group['id_data'] ?? [] as $id) {
                $map[(string) $id] = $instansi;
            }
        }

        return $map;
    }
}
