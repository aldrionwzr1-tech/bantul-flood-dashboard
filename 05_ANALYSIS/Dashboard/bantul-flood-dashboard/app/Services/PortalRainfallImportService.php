<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Pengambilan, kalibrasi, dan penyimpanan data portal curah hujan.
 *
 * Aturan kalibrasi (final):
 * - Tahun pembanding = seluruh tahun pada halaman kecuali tahun terbaru.
 * - Toleransi numerik: 0,01 mm.
 * - Minimum periode pembanding: 12 (bulan × tahun yang memiliki nilai resmi).
 * - FAIL bila ada selisih > toleransi ATAU nilai portal hilang padahal nilai resmi ada.
 * - INSUFFICIENT bila periode pembanding < 12.
 * - Data tahun terbaru hanya disimpan bila struktur VALID dan kalibrasi PASS.
 */
class PortalRainfallImportService
{
    public const TOLERANCE_MM = 0.01;

    public const MIN_CALIBRATION_PERIODS = 12;

    protected PortalRainfallService $parser;

    protected string $parserVersion;

    public function __construct(?PortalRainfallService $parser = null, ?string $parserVersion = null)
    {
        $this->parser = $parser ?? app(PortalRainfallService::class);
        $this->parserVersion = $parserVersion ?? PortalRainfallService::PARSER_VERSION;
    }

    public function buildUrl(string $idData): string
    {
        $base = rtrim((string) config('bantul.portal_rainfall_url', 'https://data.bantulkab.go.id/search/detail'), '/');
        $year = (int) now()->year;

        return $base.'?'.http_build_query([
            'data_id' => $idData,
            'ryear' => ($year - 2).' - '.$year,
        ]);
    }

    /**
     * @return array{ok: bool, http_status: ?int, html: string, error: ?string, url: string}
     */
    public function fetchHtml(string $url): array
    {
        $timeout = max(1, (int) config('bantul.portal_rainfall_timeout', 30));
        $attempts = max(1, (int) config('bantul.portal_rainfall_retry', 2));

        try {
            $response = Http::timeout($timeout)
                ->retry($attempts, 200, throw: false)
                ->withHeaders([
                    'User-Agent' => 'BantulFloodIntelligence/2.0 (Diskominfo Bantul)',
                    'Accept' => 'text/html',
                ])
                ->get($url);
        } catch (Throwable $e) {
            return ['ok' => false, 'http_status' => null, 'html' => '', 'error' => $e->getMessage(), 'url' => $url];
        }

        if (! $response->successful()) {
            return [
                'ok' => false,
                'http_status' => $response->status(),
                'html' => '',
                'error' => 'HTTP '.$response->status(),
                'url' => $url,
            ];
        }

        return ['ok' => true, 'http_status' => $response->status(), 'html' => $response->body(), 'error' => null, 'url' => $url];
    }

    /**
     * @param  array<int, array<string, mixed>>  $months
     * @param  array<int, int>  $years
     * @return array<string, mixed>
     */
    public function calibrate(string $idData, array $months, array $years, $db): array
    {
        $calibrationYears = array_slice($years, 0, -1);
        $compared = 0;
        $matched = 0;
        $mismatched = 0;
        $missingPortal = 0;
        $missingFact = 0;
        $detail = [];

        foreach ($calibrationYears as $year) {
            foreach ($months as $monthRow) {
                $month = (int) $monthRow['bulan'];
                $detailId = sprintf('%s.%03d', $idData, $month);

                $fact = $db->table('fact_curah_hujan')
                    ->where('id_data', $detailId)
                    ->where('tahun', $year)
                    ->where('bulan', $month)
                    ->where('jenis_periode', 'BULANAN')
                    ->whereNotNull('curah_hujan_mm')
                    ->whereRaw("lower(coalesce(status_data,'')) <> 'tidakada'")
                    ->value('curah_hujan_mm');

                if ($fact === null) {
                    $missingFact++;
                    continue;
                }

                $portal = $monthRow['values'][$year]['nilai'] ?? null;
                if ($portal === null) {
                    $missingPortal++;
                    continue;
                }

                $compared++;
                $diff = abs((float) $fact - (float) $portal);
                if ($diff <= self::TOLERANCE_MM) {
                    $matched++;
                } else {
                    $mismatched++;
                    if (count($detail) < 10) {
                        $detail[] = [
                            'tahun' => $year,
                            'bulan' => $month,
                            'fact' => (float) $fact,
                            'portal' => (float) $portal,
                            'selisih' => round($diff, 4),
                        ];
                    }
                }
            }
        }

        $comparable = $compared + $missingPortal;
        if ($comparable < self::MIN_CALIBRATION_PERIODS) {
            $status = 'INSUFFICIENT';
        } elseif ($mismatched > 0 || $missingPortal > 0) {
            $status = 'FAIL';
        } else {
            $status = 'PASS';
        }

        return [
            'status' => $status,
            'tahun_pembanding' => $calibrationYears,
            'periode_dibandingkan' => $compared,
            'cocok' => $matched,
            'beda' => $mismatched,
            'portal_hilang' => $missingPortal,
            'resmi_hilang' => $missingFact,
            'toleransi_mm' => self::TOLERANCE_MM,
            'minimum_periode' => self::MIN_CALIBRATION_PERIODS,
            'detail_beda' => $detail,
        ];
    }

    /**
     * Fetch, parse, kalibrasi, dan simpan satu indikator.
     *
     * @return array<string, mixed>
     */
    public function fetchAndStore(string $idData, string $instansiCode, bool $dryRun = false, ?string $connection = null): array
    {
        $url = $this->buildUrl($idData);
        $fetched = $this->fetchHtml($url);

        if (! $fetched['ok']) {
            return [
                'id_data' => $idData,
                'status' => 'FETCH_FAILED',
                'stored' => false,
                'http_status' => $fetched['http_status'],
                'parser_status' => 'FETCH_FAILED',
                'years' => [],
                'numeric_values' => 0,
                'missing_values' => 0,
                'valid_months' => 0,
                'calibration' => null,
                'failure_reason' => $fetched['error'],
                'error' => $fetched['error'],
            ];
        }

        $html = $fetched['html'];
        $sha = hash('sha256', $html);
        $parsed = $this->parser->parseHtml($html, $idData);
        $db = $connection ? DB::connection($connection) : DB::connection();

        $existing = $db->table('portal_rainfall_fetches')
            ->where('id_data', $idData)
            ->where('html_sha256', $sha)
            ->first();

        if ($existing !== null && (string) $existing->parser_version === $this->parserVersion) {
            return [
                'id_data' => $idData,
                'status' => 'SKIPPED_DUPLICATE',
                'stored' => false,
                'fetch_id' => (int) $existing->id,
                'html_sha256' => $sha,
            ];
        }

        $calibration = $parsed['ok']
            ? $this->calibrate($idData, $parsed['months'], $parsed['years'], $db)
            : [
                'status' => 'FAIL',
                'periode_dibandingkan' => 0,
                'cocok' => 0,
                'beda' => 0,
                'portal_hilang' => 0,
                'resmi_hilang' => 0,
                'detail_beda' => [],
                'alasan' => 'Struktur halaman tidak valid: '.implode(' | ', $parsed['errors']),
            ];

        $structureStatus = $parsed['ok'] ? 'VALID' : 'INVALID';
        $latestYear = $parsed['years'] !== [] ? (int) max($parsed['years']) : null;
        $canStoreLatest = $structureStatus === 'VALID' && $calibration['status'] === 'PASS' && $latestYear !== null;

        if ($dryRun) {
            $numericValues = 0;
            $missingValues = 0;
            if ($latestYear !== null) {
                foreach ($parsed['months'] as $monthRow) {
                    $value = $monthRow['values'][$latestYear] ?? null;
                    if ($value === null) {
                        continue;
                    }
                    if ($value['is_missing']) {
                        $missingValues++;
                    } else {
                        $numericValues++;
                    }
                }
            }

            $failureReason = null;
            if (! $parsed['ok']) {
                $failureReason = implode(' | ', $parsed['errors']);
            } elseif ($calibration['status'] === 'FAIL') {
                $failureReason = 'Kalibrasi gagal: '.($calibration['beda'] ?? 0).' selisih, portal hilang='.($calibration['portal_hilang'] ?? 0).'.';
            } elseif ($calibration['status'] === 'INSUFFICIENT') {
                $failureReason = 'Periode pembanding tidak mencukupi ('.($calibration['periode_dibandingkan'] ?? 0).' < '.($calibration['minimum_periode'] ?? self::MIN_CALIBRATION_PERIODS).').';
            }

            return [
                'id_data' => $idData,
                'status' => 'DRY_RUN',
                'stored' => false,
                'http_status' => $fetched['http_status'],
                'html_sha256' => $sha,
                'structure' => $structureStatus,
                'parser_status' => $structureStatus,
                'years' => $parsed['years'],
                'numeric_values' => $numericValues,
                'missing_values' => $missingValues,
                'valid_months' => $numericValues,
                'calibration' => $calibration['status'],
                'calibration_detail' => [
                    'tahun_pembanding' => $calibration['tahun_pembanding'] ?? [],
                    'periode_dibandingkan' => $calibration['periode_dibandingkan'] ?? 0,
                    'cocok' => $calibration['cocok'] ?? 0,
                    'beda' => $calibration['beda'] ?? 0,
                    'portal_hilang' => $calibration['portal_hilang'] ?? 0,
                    'resmi_hilang' => $calibration['resmi_hilang'] ?? 0,
                    'toleransi_mm' => $calibration['toleransi_mm'] ?? self::TOLERANCE_MM,
                    'minimum_periode' => $calibration['minimum_periode'] ?? self::MIN_CALIBRATION_PERIODS,
                ],
                'tahun_terbaru' => $latestYear,
                'failure_reason' => $failureReason,
            ];
        }

        $now = now();
        $valueCount = 0;
        $fetchId = null;

        $db->transaction(function () use ($db, $existing, $idData, $instansiCode, $url, $sha, $html, $fetched, $structureStatus, $calibration, $parsed, $latestYear, $canStoreLatest, $now, &$fetchId, &$valueCount): void {
            $payload = [
                'instansi_code' => $instansiCode,
                'source_url' => $url,
                'http_status' => $fetched['http_status'],
                'byte_length' => strlen($html),
                'fetched_at' => $now,
                'parser_version' => $this->parserVersion,
                'structure_status' => $structureStatus,
                'calibration_status' => $calibration['status'],
                'calibration_detail' => json_encode($calibration, JSON_UNESCAPED_UNICODE),
                'error_message' => $parsed['ok'] ? null : implode(' | ', $parsed['errors']),
                'updated_at' => $now,
            ];

            if ($existing !== null) {
                $fetchId = (int) $existing->id;
                $db->table('portal_rainfall_fetches')->where('id', $fetchId)->update($payload);
                $db->table('portal_rainfall_values')->where('fetch_id', $fetchId)->delete();
            } else {
                $fetchId = (int) $db->table('portal_rainfall_fetches')->insertGetId($payload + [
                    'id_data' => $idData,
                    'html_sha256' => $sha,
                    'created_at' => $now,
                ]);
            }

            if (! $canStoreLatest) {
                return;
            }

            $rows = [];
            foreach ($parsed['months'] as $monthRow) {
                $value = $monthRow['values'][$latestYear] ?? null;
                if ($value === null) {
                    continue;
                }
                $rows[] = [
                    'fetch_id' => $fetchId,
                    'id_data' => $idData,
                    'data_id_detail' => (string) ($monthRow['data_id'] ?? sprintf('%s.%03d', $idData, $monthRow['bulan'])),
                    'tahun' => $latestYear,
                    'bulan' => (int) $monthRow['bulan'],
                    'nilai' => $value['nilai'],
                    'status_raw' => $value['status_raw'],
                    'status_normalized' => $value['status_normalized'],
                    'is_missing' => $value['is_missing'],
                    'is_zero' => $value['is_zero'],
                    'period_type' => 'BULANAN',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            if ($rows !== []) {
                $db->table('portal_rainfall_values')->insert($rows);
                $valueCount = count($rows);
            }
        });

        return [
            'id_data' => $idData,
            'status' => $canStoreLatest ? 'STORED' : 'STORED_CALIBRATION_'.$calibration['status'],
            'stored' => true,
            'fetch_id' => $fetchId,
            'html_sha256' => $sha,
            'structure' => $structureStatus,
            'calibration' => $calibration['status'],
            'tahun_terbaru' => $latestYear,
            'values_stored' => $valueCount,
        ];
    }
}
