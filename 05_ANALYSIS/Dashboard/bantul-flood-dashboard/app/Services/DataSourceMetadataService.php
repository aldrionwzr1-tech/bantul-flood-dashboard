<?php

namespace App\Services;

use App\Models\DimKalurahan;
use App\Models\DimKapanewon;
use App\Models\DimStasiun;
use App\Models\FactCurahHujan;
use App\Models\FactCurahHujanInterpolasi;
use App\Models\FactPermukimanRawan;
use App\Models\FactRisikoBanjir;
use App\Models\WfsSyncLog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Metadata kesegaran seluruh sumber data.
 *
 * Status sinkronisasi curah hujan berasal dari PostgreSQL (`api_sync_logs`),
 * bukan dari berkas status JSON. Untuk sumber WFS, PostgreSQL adalah sumber
 * keadaan tersimpan; riwayat percobaan WFS belum tersedia di database.
 */
class DataSourceMetadataService
{
    public const STATUS_SUCCESS = 'SUCCESS';
    public const STATUS_PARTIAL = 'PARTIAL';
    public const STATUS_FAILED = 'FAILED';
    public const STATUS_OUT_OF_SYNC = 'OUT_OF_SYNC';
    public const STATUS_NO_SYNC_LOG = 'NO_SYNC_LOG';
    public const STATUS_STATIC_AVAILABLE = 'STATIC_AVAILABLE';
    public const STATUS_NO_DATA = 'NO_DATA';
    public const STATUS_METADATA_FILE_MISMATCH = 'METADATA_FILE_MISMATCH';

    private ?bool $wfsLogTableExists = null;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getAll(): array
    {
        return [
            $this->rainfallApiMetadata(),
            $this->settlementMetadata('KALURAHAN'),
            $this->settlementMetadata('KAPANEWON'),
            $this->riskMetadata(),
            $this->stationMetadata(),
            $this->idwMetadata(),
            $this->portalRainfallMetadata(),
        ];
    }

    /**
     * Metadata sumber pelengkap dari halaman statistik Satu Data.
     *
     * @return array<string, mixed>
     */
    private function portalRainfallMetadata(): array
    {
        $portal = app(PortalRainfallDataService::class)->getLatest();
        $years = array_map('intval', $portal['years'] ?? []);
        $period = $years === []
            ? null
            : (count($years) === 1 ? (string) $years[0] : min($years).'–'.max($years));

        $status = match ($portal['status'] ?? '') {
            'AVAILABLE' => self::STATUS_PARTIAL,
            'DISABLED' => 'DISABLED',
            default => self::STATUS_NO_DATA,
        };

        return [
            'source_name' => 'Satu Data Bantul - Portal HTML',
            'source_type' => 'portal_html',
            'endpoint' => (string) config('bantul.portal_rainfall_url'),
            'last_attempt' => $portal['fetched_at'] ?? null,
            'last_success' => $portal['fetched_at'] ?? null,
            'source_period' => $period,
            'stored_period' => $period,
            'status' => $status,
            'coverage_status' => $portal['status'] ?? 'NO_DATA',
            'year_status' => $portal['year_status'] ?? [],
            'record_count' => (int) ($portal['record_count'] ?? 0),
            'metadata_source' => 'postgres:portal_rainfall_values',
            'notes' => 'Data pelengkap dari halaman statistik; bukan API resmi dan selalu PARTIAL.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function rainfallApiMetadata(): array
    {
        $lastAttempt = DB::table('api_sync_logs')->max('executed_at');
        $lastSuccess = DB::table('api_sync_logs')
            ->where('sync_status', self::STATUS_SUCCESS)
            ->max('executed_at');

        $attemptRows = $lastAttempt !== null
            ? DB::table('api_sync_logs')->where('executed_at', $lastAttempt)->get()
            : collect();
        $successCount = $attemptRows->where('sync_status', self::STATUS_SUCCESS)->count();
        $attemptCount = $attemptRows->count();

        $storedPeriod = $this->periodFromYears(
            FactCurahHujan::query()->distinct()->orderBy('tahun')->pluck('tahun')->all()
        );
        $sourcePeriod = $this->rainfallSnapshotPeriod();

        if ($lastAttempt === null) {
            $status = self::STATUS_NO_SYNC_LOG;
        } elseif ($attemptCount > 0 && $successCount === $attemptCount) {
            $status = self::STATUS_SUCCESS;
        } elseif ($successCount > 0) {
            $status = self::STATUS_PARTIAL;
        } else {
            $status = self::STATUS_FAILED;
        }

        if ($status === self::STATUS_SUCCESS
            && $sourcePeriod !== null
            && $storedPeriod !== null
            && $this->maxYear($sourcePeriod) > $this->maxYear($storedPeriod)) {
            $status = self::STATUS_OUT_OF_SYNC;
        }

        $rainfallCoverage = $this->rainfallCoverage();

        return [
            'source_name' => 'Satu Data Bantul - Curah Hujan',
            'source_type' => 'api',
            'endpoint' => (string) config('bantul.satu_data_base_url'),
            'last_attempt' => $lastAttempt,
            'last_success' => $lastSuccess,
            'source_period' => $sourcePeriod,
            'stored_period' => $storedPeriod,
            'status' => $status,
            'coverage_status' => $rainfallCoverage['status'],
            'coverage_detail' => $rainfallCoverage['detail'],
            'record_count' => FactCurahHujan::count(),
            'metadata_source' => 'postgres:api_sync_logs',
            'indicator_attempt_count' => $attemptCount,
            'indicator_success_count' => $successCount,
            'notes' => 'Snapshot JSON dipertahankan sebagai arsip pemulihan; status dihitung dari api_sync_logs.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function settlementMetadata(string $level): array
    {
        $isKapanewon = $level === 'KAPANEWON';
        $query = FactPermukimanRawan::query()->where('level_wilayah', $level);

        $years = FactPermukimanRawan::query()
            ->where('level_wilayah', $level)
            ->distinct()
            ->orderBy('tahun')
            ->pluck('tahun')
            ->all();
        $storedPeriod = $this->periodFromYears($years);
        $latest = ! empty($years) ? max(array_map('intval', $years)) : null;

        $total = $isKapanewon ? DimKapanewon::count() : DimKalurahan::count();
        $covered = $latest !== null
            ? FactPermukimanRawan::query()
                ->where('level_wilayah', $level)
                ->where('tahun', $latest)
                ->whereNotNull('luas_permukiman_rawan_ha')
                ->distinct()
                ->count('kode_wilayah')
            : 0;

        $sourcePeriod = $this->settlementSnapshotPeriod($level);
        $history = $this->wfsHistory($isKapanewon ? 'permukiman_kapanewon' : 'permukiman_kalurahan');
        $coverageStatus = $latest === null
            ? self::STATUS_NO_DATA
            : ($covered >= $total ? self::STATUS_SUCCESS : self::STATUS_PARTIAL);

        return [
            'source_name' => $isKapanewon
                ? 'WFS Geoportal - Permukiman Rawan (Kapanewon)'
                : 'WFS Geoportal - Permukiman Rawan (Kalurahan)',
            'source_type' => 'wfs',
            'endpoint' => $isKapanewon
                ? (string) config('bantul.geoserver_wfs_settlement_kapanewon_url')
                : (string) config('bantul.geoserver_wfs_settlement_kalurahan_url'),
            'last_attempt' => $history['last_attempt'],
            'last_success' => $history['last_success'],
            'source_period' => $sourcePeriod,
            'stored_period' => $storedPeriod,
            'status' => $history['status'],
            'coverage_status' => $coverageStatus,
            'cycle_status' => $history['cycle_status'],
            'record_count' => FactPermukimanRawan::query()->where('level_wilayah', $level)->count(),
            'metadata_source' => 'postgres:wfs_sync_logs+data',
            'latest_year' => $latest,
            'latest_year_covered' => $covered,
            'latest_year_total' => $total,
            'notes' => 'Status sinkronisasi dari wfs_sync_logs; status cakupan data dihitung terpisah dari nilai tersimpan.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function riskMetadata(): array
    {
        $count = FactRisikoBanjir::count();
        $history = $this->wfsHistory('trisk_banjir');

        return [
            'source_name' => 'WFS Geoportal - Risiko Banjir',
            'source_type' => 'wfs',
            'endpoint' => (string) config('bantul.geoserver_wfs_risk_url'),
            'last_attempt' => $history['last_attempt'],
            'last_success' => $history['last_success'],
            'source_period' => 'Statis',
            'stored_period' => 'Statis',
            'status' => $history['status'],
            'coverage_status' => $count > 0 ? self::STATUS_STATIC_AVAILABLE : self::STATUS_NO_DATA,
            'cycle_status' => $history['cycle_status'],
            'record_count' => $count,
            'metadata_source' => 'postgres:wfs_sync_logs+data',
            'notes' => 'Zonasi risiko statis tanpa dimensi tahun.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function stationMetadata(): array
    {
        $count = DimStasiun::count();
        $history = $this->wfsHistory('stasiun_hujan');

        return [
            'source_name' => 'WFS Geoportal - Stasiun Hujan Spasial',
            'source_type' => 'wfs',
            'endpoint' => (string) config('bantul.geoserver_wfs_stations_url'),
            'last_attempt' => $history['last_attempt'],
            'last_success' => $history['last_success'],
            'source_period' => 'Statis',
            'stored_period' => 'Statis',
            'status' => $history['status'],
            'coverage_status' => $count > 0 ? self::STATUS_STATIC_AVAILABLE : self::STATUS_NO_DATA,
            'cycle_status' => $history['cycle_status'],
            'record_count' => $count,
            'metadata_source' => 'postgres:wfs_sync_logs+data',
            'notes' => 'Titik stasiun referensi; jumlah indikator curah hujan terpisah.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function idwMetadata(): array
    {
        $preferred = FactCurahHujanInterpolasi::preferredYear();
        $storedPeriod = $this->periodFromYears(
            FactCurahHujanInterpolasi::query()->distinct()->orderBy('tahun')->pluck('tahun')->all()
        );

        $fileInfo = app(RainfallDataService::class)->getRainfallLayerFileInfo();
        $recordCount = $preferred !== null
            ? FactCurahHujanInterpolasi::query()->where('tahun', $preferred['tahun'])->count()
            : 0;
        $lastSuccess = $preferred !== null
            ? FactCurahHujanInterpolasi::query()->where('tahun', $preferred['tahun'])->max('generated_at')
            : null;

        $status = self::STATUS_NO_DATA;
        if ($preferred !== null) {
            if (! $fileInfo['available']) {
                $status = self::STATUS_METADATA_FILE_MISMATCH;
            } elseif ($preferred['is_partial']) {
                $status = self::STATUS_PARTIAL;
            } else {
                $status = self::STATUS_SUCCESS;
            }
        }

        $idwCoverage = $this->idwCoverage();

        return [
            'source_name' => 'Interpolasi IDW (turunan)',
            'source_type' => 'derived',
            'endpoint' => '/api/geospatial/layers/rainfall',
            'last_attempt' => null,
            'last_success' => $lastSuccess !== null ? (string) $lastSuccess : null,
            'source_period' => $storedPeriod,
            'stored_period' => $storedPeriod,
            'status' => $status,
            'coverage_status' => $idwCoverage['status'],
            'coverage_detail' => $idwCoverage['detail'],
            'record_count' => $recordCount,
            'total_record_count' => FactCurahHujanInterpolasi::count(),
            'metadata_source' => 'postgres+file_verified',
            'preferred_year' => $preferred['tahun'] ?? null,
            'preferred_year_status' => $preferred === null ? null : ($preferred['is_partial'] ? 'PARTIAL' : 'FULL'),
            'geojson_period' => $fileInfo['tahun'],
            'geojson_available' => (bool) $fileInfo['available'],
            'notes' => 'Metadata tahun dan berkas GeoJSON diverifikasi harus sama.',
        ];
    }

    /**
     * Riwayat sinkronisasi WFS per layer dari PostgreSQL.
     *
     * @return array{last_attempt: ?string, last_success: ?string, status: string, cycle_status: string}
     */
    private function wfsHistory(string $layer): array
    {
        if (! $this->wfsLogTableExists()) {
            return [
                'last_attempt' => null,
                'last_success' => null,
                'status' => self::STATUS_NO_SYNC_LOG,
                'cycle_status' => self::STATUS_NO_SYNC_LOG,
            ];
        }

        $lastAttempt = WfsSyncLog::query()->where('layer', $layer)->max('executed_at');
        $lastSuccess = WfsSyncLog::query()
            ->where('layer', $layer)
            ->where('status', self::STATUS_SUCCESS)
            ->max('executed_at');
        $latest = WfsSyncLog::query()
            ->where('layer', $layer)
            ->orderByDesc('executed_at')
            ->orderByDesc('id')
            ->first();

        $status = self::STATUS_NO_SYNC_LOG;
        if ($latest !== null) {
            $status = strtoupper((string) $latest->status);
            if (! in_array($status, [self::STATUS_SUCCESS, self::STATUS_FAILED, self::STATUS_PARTIAL], true)) {
                $status = self::STATUS_FAILED;
            }
        }

        $lastCycleId = WfsSyncLog::query()
            ->orderByDesc('executed_at')
            ->orderByDesc('id')
            ->value('cycle_id');
        $cycleStatus = self::STATUS_NO_SYNC_LOG;
        if ($lastCycleId !== null) {
            $cycleRows = WfsSyncLog::query()->where('cycle_id', $lastCycleId)->get();
            $successCount = $cycleRows->where('status', self::STATUS_SUCCESS)->count();
            $cycleStatus = $successCount === $cycleRows->count()
                ? self::STATUS_SUCCESS
                : ($successCount > 0 ? self::STATUS_PARTIAL : self::STATUS_FAILED);
        }

        return [
            'last_attempt' => $lastAttempt,
            'last_success' => $lastSuccess,
            'status' => $status,
            'cycle_status' => $cycleStatus,
        ];
    }

    private function wfsLogTableExists(): bool
    {
        if ($this->wfsLogTableExists === null) {
            try {
                $this->wfsLogTableExists = Schema::hasTable('wfs_sync_logs');
            } catch (\Throwable) {
                $this->wfsLogTableExists = false;
            }
        }

        return $this->wfsLogTableExists;
    }

    private function rainfallSnapshotPeriod(): ?string
    {
        $dir = (string) config('bantul.rainfall_json_dir', storage_path('app/rainfall_api_json'));
        $years = [];

        foreach (glob($dir.'/*.json') ?: [] as $file) {
            $data = json_decode((string) @file_get_contents($file), true);
            foreach (($data['data']['result'] ?? []) as $item) {
                foreach (($item['value'] ?? []) as $value) {
                    $year = (int) ($value['year'] ?? 0);
                    if ($year >= 2000) {
                        $years[$year] = true;
                    }
                }
            }
        }

        return $this->periodFromYears(array_keys($years));
    }

    private function settlementSnapshotPeriod(string $level): ?string
    {
        $cacheKey = 'data_source_meta_settlement_snapshot_'.strtolower($level);

        return Cache::remember($cacheKey, 3600, function () use ($level): ?string {
            $file = $level === 'KAPANEWON'
                ? storage_path('app/geospatial/settlement_kapanewon_2023.geojson')
                : storage_path('app/geospatial/settlement_kalurahan_2023.geojson');
            if (! is_file($file)) {
                return null;
            }

            $data = json_decode((string) @file_get_contents($file), true);
            $years = [];
            foreach (($data['features'] ?? []) as $feature) {
                foreach (array_keys($feature['properties'] ?? []) as $key) {
                    if (preg_match('/^tahun_(\d{4})$/', (string) $key, $m)) {
                        $years[(int) $m[1]] = true;
                    }
                }
            }

            return $this->periodFromYears(array_keys($years));
        });
    }

    /**
     * @param  iterable<int|string>  $years
     */
    private function periodFromYears(iterable $years): ?string
    {
        $list = collect($years)
            ->map(static fn ($y): int => (int) $y)
            ->filter(static fn (int $y): bool => $y >= 2000)
            ->unique()
            ->sort()
            ->values();

        if ($list->isEmpty()) {
            return null;
        }

        return $list->count() === 1
            ? (string) $list->first()
            : $list->first().'–'.$list->last();
    }

    private function rainfallCoverage(): array
    {
        try {
            $expectedIndicators = $this->expectedRainfallIndicators();
            $years = FactCurahHujan::query()
                ->distinct()
                ->orderBy('tahun')
                ->pluck('tahun')
                ->map(static fn ($year): int => (int) $year)
                ->filter(static fn (int $year): bool => $year >= 2000)
                ->values()
                ->all();

            if ($expectedIndicators <= 0 || $years === []) {
                return ['status' => 'NOT_EVALUATED', 'detail' => [
                    'reason' => 'Target indikator atau tahun data belum diketahui.',
                    'indicators_expected' => $expectedIndicators,
                    'years' => $years,
                ]];
            }

            $expectedCells = $expectedIndicators * count($years) * 13;
            $validCells = FactCurahHujan::query()
                ->whereNotNull('curah_hujan_mm')
                ->whereRaw("lower(coalesce(status_data,'')) <> 'tidakada'")
                ->count();

            $pct = round(min(100, ($validCells / max(1, $expectedCells)) * 100), 1);
            $status = $validCells === 0 ? 'NO_DATA' : ($validCells >= $expectedCells ? 'SUCCESS' : 'PARTIAL');

            return ['status' => $status, 'detail' => [
                'indicators_expected' => $expectedIndicators,
                'years' => [$years[0], $years[count($years) - 1]],
                'expected_cells' => $expectedCells,
                'valid_cells' => $validCells,
                'coverage_pct' => $pct,
                'method' => 'sel valid / (indikator x tahun x 13 periode)',
            ]];
        } catch (\Throwable $e) {
            return ['status' => 'NOT_EVALUATED', 'detail' => ['reason' => 'Query cakupan gagal: '.$e->getMessage()]];
        }
    }

    private function expectedRainfallIndicators(): int
    {
        $groups = config('bantul.rainfall_indicators', []);
        $count = 0;
        if (is_array($groups)) {
            foreach ($groups as $group) {
                $count += count($group['id_data'] ?? []);
            }
        }

        return $count;
    }

    private function idwCoverage(): array
    {
        try {
            $preferred = FactCurahHujanInterpolasi::preferredYear();
            if ($preferred === null) {
                return ['status' => 'NO_DATA', 'detail' => ['reason' => 'Belum ada hasil interpolasi IDW.']];
            }

            $year = (int) $preferred['tahun'];
            $rows = FactCurahHujanInterpolasi::query()->where('tahun', $year)->count();
            $stations = (int) (FactCurahHujanInterpolasi::query()->where('tahun', $year)->max('jumlah_stasiun_pengamat') ?? 0);
            $expectedRows = DimKapanewon::count() + DimKalurahan::count();
            $yearStatus = $preferred['is_partial'] ? 'PARTIAL' : 'FULL';

            if ($expectedRows <= 0 || $stations < 3) {
                return ['status' => 'NOT_EVALUATED', 'detail' => [
                    'reason' => 'Metadata dasar (wilayah tujuan atau stasiun valid) tidak lengkap.',
                    'tahun' => $year,
                    'rows' => $rows,
                    'stations' => $stations,
                    'expected_rows' => $expectedRows,
                ]];
            }

            $pct = round(min(100, ($rows / max(1, $expectedRows)) * 100), 1);
            $status = $rows === 0
                ? 'NO_DATA'
                : (($yearStatus === 'FULL' && $rows >= $expectedRows) ? 'SUCCESS' : 'PARTIAL');

            return ['status' => $status, 'detail' => [
                'tahun' => $year,
                'year_status' => $yearStatus,
                'rows' => $rows,
                'expected_rows' => $expectedRows,
                'stations' => $stations,
                'coverage_pct' => $pct,
            ]];
        } catch (\Throwable $e) {
            return ['status' => 'NOT_EVALUATED', 'detail' => ['reason' => 'Query cakupan gagal: '.$e->getMessage()]];
        }
    }

    private function maxYear(string $period): int
    {
        return (int) substr(trim($period), -4);
    }
}
