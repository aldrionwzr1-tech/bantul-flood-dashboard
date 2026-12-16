<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Membaca nilai portal terbaru (pelengkap 2026) dari tabel terpisah.
 *
 * Sumber ini TIDAK pernah menggabungkan datanya ke fact_curah_hujan,
 * analytics tahunan resmi, atau perhitungan IDW. Seluruh tahun portal
 * selalu berstatus PARTIAL.
 */
class PortalRainfallDataService
{
    public const SOURCE_KIND = 'PORTAL_HTML_SUPPLEMENT';

    public const SOURCE_LABEL = 'Portal HTML (bukan API resmi)';

    protected ?string $connection;

    public function __construct(?string $connection = null)
    {
        $this->connection = $connection;
    }

    public function isEnabled(): bool
    {
        return (bool) config('bantul.portal_rainfall_enabled', false);
    }

    public function hasTables(): bool
    {
        try {
            $schema = Schema::connection($this->connection ?? config('database.default'));

            return $schema->hasTable('portal_rainfall_fetches')
                && $schema->hasTable('portal_rainfall_values');
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function getLatest(): array
    {
        $empty = [
            'available' => false,
            'status' => 'DISABLED',
            'source_kind' => self::SOURCE_KIND,
            'source_label' => self::SOURCE_LABEL,
            'years' => [],
            'year_status' => [],
            'fetched_at' => null,
            'record_count' => 0,
            'indicators' => [],
        ];

        if (! $this->isEnabled()) {
            return $empty;
        }
        if (! $this->hasTables()) {
            return array_merge($empty, ['status' => 'TABLE_UNAVAILABLE']);
        }

        try {
            $db = $this->connection ? DB::connection($this->connection) : DB::connection();

            // Hanya fetch yang struktur VALID dan kalibrasi PASS yang boleh disajikan.
            $fetches = $db->table('portal_rainfall_fetches')
                ->where('structure_status', 'VALID')
                ->where('calibration_status', 'PASS')
                ->orderByDesc('fetched_at')
                ->orderByDesc('id')
                ->get(['id', 'id_data', 'fetched_at', 'html_sha256', 'parser_version']);

            $latestByIndicator = [];
            foreach ($fetches as $fetch) {
                if (! isset($latestByIndicator[$fetch->id_data])) {
                    $latestByIndicator[$fetch->id_data] = $fetch;
                }
            }
            if ($latestByIndicator === []) {
                return array_merge($empty, ['status' => 'NO_DATA']);
            }

            $indicatorByFetchId = [];
            $indicators = [];
            foreach ($latestByIndicator as $idData => $fetch) {
                $indicatorByFetchId[$fetch->id] = $idData;
                $indicators[$idData] = [
                    'fetched_at' => (string) $fetch->fetched_at,
                    'html_sha256' => (string) $fetch->html_sha256,
                    'parser_version' => (string) $fetch->parser_version,
                    'months' => [],
                ];
            }

            $values = $db->table('portal_rainfall_values')
                ->whereIn('fetch_id', array_keys($indicatorByFetchId))
                ->orderBy('tahun')
                ->orderBy('bulan')
                ->get(['fetch_id', 'tahun', 'bulan', 'nilai', 'is_missing', 'is_zero', 'status_raw', 'status_normalized']);

            $years = [];
            foreach ($values as $value) {
                $years[(int) $value->tahun] = true;
                $idData = $indicatorByFetchId[$value->fetch_id] ?? null;
                if ($idData === null) {
                    continue;
                }
                $indicators[$idData]['months'][(int) $value->bulan] = [
                    'nilai' => $value->nilai !== null ? (float) $value->nilai : null,
                    'is_missing' => (bool) $value->is_missing,
                    'is_zero' => (bool) $value->is_zero,
                    'status_raw' => $value->status_raw,
                    'status_normalized' => $value->status_normalized,
                ];
            }
            ksort($years);

            $yearList = array_map('strval', array_keys($years));
            $fetchedAt = null;
            foreach ($latestByIndicator as $fetch) {
                if ($fetchedAt === null || (string) $fetch->fetched_at > $fetchedAt) {
                    $fetchedAt = (string) $fetch->fetched_at;
                }
            }

            return [
                'available' => $years !== [],
                'status' => $years !== [] ? 'AVAILABLE' : 'NO_DATA',
                'source_kind' => self::SOURCE_KIND,
                'source_label' => self::SOURCE_LABEL,
                'years' => array_keys($years),
                'year_status' => array_fill_keys($yearList, 'PARTIAL'),
                'fetched_at' => $fetchedAt,
                'record_count' => $values->count(),
                'indicators' => $indicators,
            ];
        } catch (Throwable) {
            return array_merge($empty, ['status' => 'ERROR']);
        }
    }
}
