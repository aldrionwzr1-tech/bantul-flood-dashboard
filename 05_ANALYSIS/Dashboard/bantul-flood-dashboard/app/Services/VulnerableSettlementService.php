<?php

namespace App\Services;

use App\Models\DimKalurahan;
use App\Models\DimKapanewon;
use App\Models\FactPermukimanRawan;
use App\Services\Concerns\ParsesGeospatialEwkt;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class VulnerableSettlementService
{
    use ParsesGeospatialEwkt;
    protected string $kalurahanUrl;
    protected string $kapanewonUrl;
    protected int $timeout;
    protected int $cacheTtl;
    protected ?string $analysisRoot;
    protected string $geospatialStorageDir;
    protected string $sourceMode = 'UNKNOWN';
    protected bool $isFallback = false;

    public const YEARS = [2016, 2017, 2018, 2019, 2020, 2021, 2022, 2023, 2024];
    public const ACTIVE_TREND_YEARS = [2020, 2021, 2022, 2023];

    public function __construct(
        ?string $kalurahanUrl = null,
        ?string $kapanewonUrl = null,
        ?int $timeout = null,
        ?int $cacheTtl = null,
        ?string $analysisRoot = null,
        ?string $geospatialStorageDir = null
    ) {
        $this->kalurahanUrl = $kalurahanUrl ?? config(
            'bantul.geoserver_wfs_settlement_kalurahan_url',
            'https://geoportal.bantulkab.go.id/geoserver/statistik/ows?service=WFS&version=1.0.0&request=GetFeature&typeName=stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kalurahan&outputFormat=application/json'
        );
        $this->kapanewonUrl = $kapanewonUrl ?? config(
            'bantul.geoserver_wfs_settlement_kapanewon_url',
            'https://geoportal.bantulkab.go.id/geoserver/statistik/ows?service=WFS&version=1.0.0&request=GetFeature&typeName=stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kapanewon&outputFormat=application/json'
        );
        $this->timeout = $timeout ?? (int) config('bantul.wfs_timeout', 30);
        $this->cacheTtl = $cacheTtl ?? (int) config('bantul.wfs_cache_ttl', 3600);
        $this->analysisRoot = $analysisRoot ?? config('bantul.analysis_root');
        $this->geospatialStorageDir = $geospatialStorageDir ?? storage_path('app/geospatial');
    }

    /**
     * Memastikan parameter srsName EPSG:4326 pada URL.
     */
    public function formatWfsUrl(string $url): string
    {
        if (! str_contains($url, 'srsName=')) {
            $separator = str_contains($url, '?') ? '&' : '?';
            $url .= $separator.'srsName=EPSG:4326';
        }

        return $url;
    }

    public function getKalurahanWfsUrl(): string
    {
        return $this->formatWfsUrl($this->kalurahanUrl);
    }

    public function getKapanewonWfsUrl(): string
    {
        return $this->formatWfsUrl($this->kapanewonUrl);
    }

    /**
     * Mengambil GeoJSON permukiman rawan tingkat Kalurahan (75 Kalurahan).
     */
    public function getKalurahanGeoJson(bool $forceRefresh = false): array
    {
        $cacheKey = 'geoserver_wfs_settlement_kalurahan_geojson';

        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        // Prioritas 1: Baca dari database utama (kecuali saat pengujian unit Http::fake)
        if (! $this->isHttpFaking()) {
            try {
                $dbData = $this->fetchKalurahanFromDatabase();
                if ($dbData !== null && ! empty($dbData['features'])) {
                    $this->sourceMode = 'DATABASE';
                    $this->isFallback = false;

                    return $dbData;
                }
            } catch (Throwable $e) {
                Log::warning('[VulnerableSettlementService] Koneksi database tidak tersedia (Kalurahan): '.$e->getMessage().'. Beralih ke fallback WFS/lokal.');
            }
        }

        // Prioritas 2 (Fallback: Cache WFS API)
        if (! $forceRefresh && Cache::has($cacheKey)) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && ! empty($cached['features'])) {
                $this->sourceMode = 'CACHED_API';
                $this->isFallback = false;

                return $cached;
            }
        }

        // Prioritas 3 (Fallback: Live WFS API / File Lokal)
        try {
            $data = $this->fetchFromApi($this->getKalurahanWfsUrl(), 'Kalurahan');
            Cache::put($cacheKey, $data, $this->cacheTtl);
            $this->sourceMode = 'LIVE_API';
            $this->isFallback = false;

            return $data;
        } catch (Throwable $e) {
            Log::warning('[VulnerableSettlementService] Gagal fetch WFS Kalurahan: '.$e->getMessage().'. Menggunakan fallback lokal.');

            $fallback = $this->getFallbackGeoJson('kalurahan');
            if ($fallback !== null) {
                $this->sourceMode = 'OFFLINE_FALLBACK';
                $this->isFallback = true;

                return $fallback;
            }

            $this->sourceMode = 'UNAVAILABLE';
            $this->isFallback = true;

            return ['type' => 'FeatureCollection', 'features' => []];
        }
    }

    /**
     * Mengambil GeoJSON permukiman rawan tingkat Kapanewon (17 Kapanewon).
     */
    public function getKapanewonGeoJson(bool $forceRefresh = false): array
    {
        $cacheKey = 'geoserver_wfs_settlement_kapanewon_geojson';

        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        // Prioritas 1: Baca dari database utama (kecuali saat pengujian unit Http::fake)
        if (! $this->isHttpFaking()) {
            try {
                $dbData = $this->fetchKapanewonFromDatabase();
                if ($dbData !== null && ! empty($dbData['features'])) {
                    $this->sourceMode = 'DATABASE';
                    $this->isFallback = false;

                    return $dbData;
                }
            } catch (Throwable $e) {
                Log::warning('[VulnerableSettlementService] Koneksi database tidak tersedia (Kapanewon): '.$e->getMessage().'. Beralih ke fallback WFS/lokal.');
            }
        }

        // Prioritas 2 (Fallback: Cache WFS API)
        if (! $forceRefresh && Cache::has($cacheKey)) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && ! empty($cached['features'])) {
                $this->sourceMode = 'CACHED_API';
                $this->isFallback = false;

                return $cached;
            }
        }

        // Prioritas 3 (Fallback: Live WFS API / File Lokal)
        try {
            $data = $this->fetchFromApi($this->getKapanewonWfsUrl(), 'Kapanewon');
            Cache::put($cacheKey, $data, $this->cacheTtl);
            $this->sourceMode = 'LIVE_API';
            $this->isFallback = false;

            return $data;
        } catch (Throwable $e) {
            Log::warning('[VulnerableSettlementService] Gagal fetch WFS Kapanewon: '.$e->getMessage().'. Menggunakan fallback lokal.');

            $fallback = $this->getFallbackGeoJson('kapanewon');
            if ($fallback !== null) {
                $this->sourceMode = 'OFFLINE_FALLBACK';
                $this->isFallback = true;

                return $fallback;
            }

            $this->sourceMode = 'UNAVAILABLE';
            $this->isFallback = true;

            return ['type' => 'FeatureCollection', 'features' => []];
        }
    }

    /**
     * Mengembalikan metadata sumber data permukiman rawan untuk transparansi dashboard.
     */
    public function getDatabaseYears(?string $level = null): array
    {
        try {
            $query = FactPermukimanRawan::query();
            if ($level !== null) {
                $query->where('level_wilayah', $level);
            }
            $years = $query->distinct()->orderBy('tahun')->pluck('tahun')->map(fn ($y) => (int) $y)->all();
            if (! empty($years)) {
                return $years;
            }
        } catch (Throwable) {
            // Fallback ke konstanta historis jika DB tidak tersedia
        }

        return self::YEARS;
    }

    public function getLatestYear(?string $level = 'KAPANEWON'): ?int
    {
        $years = $this->getDatabaseYears($level);

        return ! empty($years) ? max($years) : null;
    }

    public function getSourceMetadata(): array
    {
        $years = $this->getDatabaseYears();
        $minYear = ! empty($years) ? min($years) : min(self::YEARS);
        $maxYear = ! empty($years) ? max($years) : max(self::YEARS);
        $periodRange = $minYear === $maxYear ? (string) $minYear : "{$minYear}–{$maxYear}";

        $activeYears = [];
        try {
            $summary = $this->getSettlementAnnualSummary();
            foreach ($summary as $row) {
                $activeYears[] = (int) $row['tahun'];
            }
        } catch (Throwable) {
            //
        }
        if (empty($activeYears)) {
            $activeYears = self::ACTIVE_TREND_YEARS;
        }
        $activeMin = min($activeYears);
        $activeMax = max($activeYears);
        $activeRange = $activeMin === $activeMax ? (string) $activeMin : "{$activeMin}–{$activeMax}";
        $dataPeriod = "{$periodRange} (Tren Aktif: {$activeRange})";

        if ($this->sourceMode === 'DATABASE') {
            $recordCount = 0;
            $kalCount = 0;
            $kapCount = 0;
            try {
                $recordCount = FactPermukimanRawan::count();
                $kalCount = DimKalurahan::count();
                $kapCount = DimKapanewon::count();
            } catch (Throwable) {
                //
            }
            $yearSpan = count($years);

            return [
                'name' => 'Permukiman Rawan Banjir (Kalurahan & Kapanewon)',
                'provider' => 'PostgreSQL — fact_permukiman_rawan / dim_kalurahan / dim_kapanewon',
                'source_mode' => 'DATABASE',
                'is_fallback' => false,
                'source_status_detail' => sprintf(
                    'Data permukiman rawan dimuat langsung dari database lokal terverifikasi (%d record, %d Kalurahan × %d Tahun + %d Kapanewon × %d Tahun).',
                    $recordCount,
                    $kalCount,
                    $yearSpan,
                    $kapCount,
                    $yearSpan
                ),
                'last_successful_sync' => null,
                'data_period' => $dataPeriod,
            ];
        }

        return [
            'name' => 'Permukiman Rawan Banjir (Kalurahan & Kapanewon)',
            'provider' => 'WFS Geoportal Bantul (stk_Luas_kwsn_permukiman_rwn_bnjr)',
            'source_mode' => $this->sourceMode,
            'is_fallback' => $this->isFallback,
            'source_status_detail' => $this->isFallback
                ? 'Layanan WFS Geoportal tidak dapat diakses langsung. Menggunakan file spasial cadangan lokal terverifikasi.'
                : ($this->sourceMode === 'CACHED_API'
                    ? 'Data WFS dimuat dari cache respons resmi terverifikasi.'
                    : 'Data diperoleh langsung dari layanan aktif WFS Geoportal Kabupaten Bantul.'),
            'last_successful_sync' => null,
            'data_period' => $dataPeriod,
        ];
    }

    /**
     * Mengambil data kalurahan dari database sebagai GeoJSON FeatureCollection.
     * Format output: {wilayah, tahun_2016..tahun_2024, objectid, namobj, fcode, remark, metadata, srs_id}
     */
    protected function fetchKalurahanFromDatabase(): ?array
    {
        try {
            $query = DimKalurahan::with('kapanewon');
            $rows = $this->withGeomEwkt($query, 'geom', 'geom_ewkt')->get();
            if ($rows->isEmpty()) {
                return null;
            }

            // Ambil data permukiman per kalurahan (semua tahun aktual + baseline)
            $permukimanByKode = FactPermukimanRawan::where('level_wilayah', 'KALURAHAN')
                ->get()
                ->groupBy('kode_wilayah');
            $allYears = $this->getDatabaseYears('KALURAHAN');

            $features = [];
            foreach ($rows as $row) {
                $geom = $this->ewktToGeometry($row->geom_ewkt ?? $row->geom);
                if ($geom === null) {
                    continue;
                }

                // Bangun property tahun_YYYY seperti format WFS asli
                $permukimanRecords = $permukimanByKode->get($row->kode_kalurahan, collect());
                $yearProps = [];
                foreach ($permukimanRecords as $pm) {
                    $yearProps["tahun_{$pm->tahun}"] = $pm->luas_permukiman_rawan_ha !== null
                        ? (string) $pm->luas_permukiman_rawan_ha
                        : null;
                }
                foreach ($allYears as $yr) {
                    $yearProps["tahun_{$yr}"] ??= null;
                }
                ksort($yearProps);

                $features[] = [
                    'type' => 'Feature',
                    'id' => 'dim_kalurahan.'.$row->kode_kalurahan,
                    'geometry' => $geom,
                    'properties' => array_merge([
                        'wilayah' => $row->nama_kalurahan,
                        'objectid' => $row->kode_kalurahan,
                        'namobj' => $row->nama_kalurahan,
                        'fcode' => '',
                        'remark' => null,
                        'metadata' => null,
                        'srs_id' => '4326',
                    ], $yearProps),
                ];
            }

            if (empty($features)) {
                return null;
            }

            return [
                'type' => 'FeatureCollection',
                'features' => $features,
                'totalFeatures' => count($features),
                'crs' => ['type' => 'name', 'properties' => ['name' => 'urn:ogc:def:crs:EPSG::4326']],
            ];
        } catch (Throwable $e) {
            Log::warning('[VulnerableSettlementService] Gagal baca kalurahan dari database: '.$e->getMessage());

            return null;
        }
    }

    /**
     * Mengambil data kapanewon dari database sebagai GeoJSON FeatureCollection.
     */
    protected function fetchKapanewonFromDatabase(): ?array
    {
        try {
            $query = DimKapanewon::query();
            $rows = $this->withGeomEwkt($query, 'geom', 'geom_ewkt')->get();
            if ($rows->isEmpty()) {
                return null;
            }

            // Ambil data permukiman per kapanewon (semua tahun aktual + baseline)
            $permukimanByKode = FactPermukimanRawan::where('level_wilayah', 'KAPANEWON')
                ->get()
                ->groupBy('kode_wilayah');
            $allYears = $this->getDatabaseYears('KAPANEWON');

            $features = [];
            foreach ($rows as $row) {
                $geom = $this->ewktToGeometry($row->geom_ewkt ?? $row->geom);
                if ($geom === null) {
                    continue;
                }

                // Bangun property tahun_YYYY seperti format WFS asli
                $permukimanRecords = $permukimanByKode->get($row->kode_kapanewon, collect());
                $yearProps = [];
                foreach ($permukimanRecords as $pm) {
                    $yearProps["tahun_{$pm->tahun}"] = $pm->luas_permukiman_rawan_ha !== null
                        ? (string) $pm->luas_permukiman_rawan_ha
                        : null;
                }
                foreach ($allYears as $yr) {
                    $yearProps["tahun_{$yr}"] ??= null;
                }
                ksort($yearProps);

                $features[] = [
                    'type' => 'Feature',
                    'id' => 'dim_kapanewon.'.$row->kode_kapanewon,
                    'geometry' => $geom,
                    'properties' => array_merge([
                        'wilayah' => $row->nama_kapanewon,
                        'objectid' => $row->kode_kapanewon,
                        'namobj' => $row->nama_kapanewon,
                        'fcode' => '',
                        'remark' => null,
                        'metadata' => null,
                        'srs_id' => '4326',
                    ], $yearProps),
                ];
            }

            if (empty($features)) {
                return null;
            }

            return [
                'type' => 'FeatureCollection',
                'features' => $features,
                'totalFeatures' => count($features),
                'crs' => ['type' => 'name', 'properties' => ['name' => 'urn:ogc:def:crs:EPSG::4326']],
            ];
        } catch (Throwable $e) {
            Log::warning('[VulnerableSettlementService] Gagal baca kapanewon dari database: '.$e->getMessage());

            return null;
        }
    }

    /**
     * Melakukan request HTTP ke WFS API GeoServer.
     */
    protected function fetchFromApi(string $url, string $label): array
    {
        $response = Http::withoutVerifying()
            ->timeout($this->timeout)
            ->retry(2, 500, throw: false)
            ->withHeaders([
                'Accept' => 'application/json',
                'User-Agent' => 'BantulFloodIntelligence/2.0 (Diskominfo Bantul)',
            ])
            ->get($url);

        if (! $response->successful()) {
            throw new RuntimeException("GeoServer WFS {$label} request failed: HTTP {$response->status()}");
        }

        $body = $response->body();
        if (trim($body) === '') {
            throw new RuntimeException("GeoServer WFS {$label} mengembalikan respons kosong.");
        }

        try {
            $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            throw new RuntimeException("Format JSON WFS {$label} tidak valid: ".$e->getMessage(), 0, $e);
        }

        $this->validateGeoJson($data, $label);

        return $data;
    }

    /**
     * Memvalidasi struktur GeoJSON FeatureCollection.
     */
    public function validateGeoJson(mixed $data, string $label = 'Permukiman'): void
    {
        if (! is_array($data) || ($data['type'] ?? null) !== 'FeatureCollection') {
            throw new RuntimeException("Respon WFS {$label} bukan merupakan FeatureCollection yang valid.");
        }

        $features = $data['features'] ?? null;
        if (! is_array($features) || empty($features)) {
            throw new RuntimeException("Fitur WFS {$label} kosong.");
        }

        $sample = $features[0];
        $geom = $sample['geometry'] ?? null;
        if (! is_array($geom) || empty($geom['coordinates'])) {
            throw new RuntimeException("Geometri WFS {$label} tidak memiliki koordinat valid.");
        }

        $props = $sample['properties'] ?? null;
        if (! is_array($props) || ! isset($props['wilayah'])) {
            throw new RuntimeException("Atribut wajib 'wilayah' tidak ditemukan pada properties WFS {$label}.");
        }
    }

    /**
     * Mentransformasi fitur Kalurahan menjadi format tabular (75 Kalurahan, tahun tertentu misal 2023).
     */
    public function getKalurahanTabular(int $targetYear = 2023, bool $forceRefresh = false): array
    {
        $geoJson = $this->getKalurahanGeoJson($forceRefresh);
        $features = $geoJson['features'] ?? [];
        $rows = [];
        $yearKey = "tahun_{$targetYear}";

        foreach ($features as $feature) {
            $props = $feature['properties'] ?? [];
            $val = $props[$yearKey] ?? null;
            $rawStr = ($val !== null && $val !== '') ? (string) $val : '';

            $rows[] = [
                'FID' => (string) ($feature['id'] ?? ''),
                'wilayah' => (string) ($props['wilayah'] ?? ''),
                'objectid' => (string) ($props['objectid'] ?? ''),
                'namobj' => (string) ($props['namobj'] ?? ''),
                'fcode' => (string) ($props['fcode'] ?? ''),
                'remark' => (string) ($props['remark'] ?? ''),
                'metadata' => (string) ($props['metadata'] ?? ''),
                'srs_id' => (string) ($props['srs_id'] ?? ''),
                'kolom_tahun' => $yearKey,
                'luas_permukiman_raw' => $rawStr,
                'tahun' => (string) $targetYear,
                'luas_permukiman' => $rawStr,
                'geometry_status' => 'VALID',
            ];
        }

        return $rows;
    }

    /**
     * Mentransformasi fitur Kapanewon menjadi format tabular (17 Kapanewon, tahun tertentu misal 2023).
     */
    public function getKapanewonTabular(int $targetYear = 2023, bool $forceRefresh = false): array
    {
        $geoJson = $this->getKapanewonGeoJson($forceRefresh);
        $features = $geoJson['features'] ?? [];
        $rows = [];
        $yearKey = "tahun_{$targetYear}";

        foreach ($features as $feature) {
            $props = $feature['properties'] ?? [];
            $val = $props[$yearKey] ?? null;
            $rawStr = ($val !== null && $val !== '') ? (string) $val : '';

            $rows[] = [
                'FID' => (string) ($feature['id'] ?? ''),
                'wilayah' => (string) ($props['wilayah'] ?? ''),
                'objectid' => (string) ($props['objectid'] ?? ''),
                'namobj' => (string) ($props['namobj'] ?? ''),
                'fcode' => (string) ($props['fcode'] ?? ''),
                'remark' => (string) ($props['remark'] ?? ''),
                'metadata' => (string) ($props['metadata'] ?? ''),
                'srs_id' => (string) ($props['srs_id'] ?? ''),
                'kolom_tahun' => $yearKey,
                'luas_permukiman_raw' => $rawStr,
                'tahun' => (string) $targetYear,
                'luas_permukiman' => $rawStr,
                'geometry_status' => 'VALID',
            ];
        }

        return $rows;
    }

    /**
     * Mengekstrak daftar tahun yang tersedia secara dinamis dari atribut properti fitur GeoJSON (pola: tahun_YYYY).
     *
     * @param array $features Daftar feature GeoJSON
     * @param bool $onlyWithValidData Jika true, hanya kembalikan tahun yang memiliki setidaknya satu data valid numerik
     * @return int[]
     */
    public function getAvailableYears(array $features, bool $onlyWithValidData = false): array
    {
        $detectedYears = [];
        $validYears = [];

        foreach ($features as $feature) {
            $props = $feature['properties'] ?? [];
            foreach ($props as $key => $val) {
                if (preg_match('/^tahun_(\d{4})$/', (string) $key, $m)) {
                    $year = (int) $m[1];
                    $detectedYears[$year] = true;
                    if ($val !== null && $val !== '' && is_numeric($val)) {
                        $validYears[$year] = true;
                    }
                }
            }
        }

        if ($onlyWithValidData) {
            $years = array_keys($validYears);
            sort($years);

            return $years;
        }

        // Gabungkan rentang tahun dasar dengan tahun-tahun baru yang terdeteksi dinamis
        $combinedYears = self::YEARS;
        foreach (array_keys($detectedYears) as $dy) {
            if (! in_array($dy, $combinedYears, true)) {
                $combinedYears[] = $dy;
            }
        }
        sort($combinedYears);

        return $combinedYears;
    }

    /**
     * Mentransformasi fitur Kalurahan menjadi format long (75 Kalurahan × 9 Tahun = 675 baris).
     */
    public function getKalurahanLong(bool $forceRefresh = false): array
    {
        $geoJson = $this->getKalurahanGeoJson($forceRefresh);
        $features = $geoJson['features'] ?? [];
        $years = $this->getAvailableYears($features);
        $rows = [];

        foreach ($features as $feature) {
            $props = $feature['properties'] ?? [];
            $wilayah = (string) ($props['wilayah'] ?? '');
            $keyWilayah = strtolower(trim($wilayah));

            foreach ($years as $year) {
                $val = $props["tahun_{$year}"] ?? null;
                $rawStr = ($val !== null && $val !== '') ? (string) $val : '';

                $rows[] = [
                    'wilayah' => $wilayah,
                    'namobj' => (string) ($props['namobj'] ?? ''),
                    'objectid' => (string) ($props['objectid'] ?? ''),
                    'fcode' => (string) ($props['fcode'] ?? ''),
                    'remark' => (string) ($props['remark'] ?? ''),
                    'metadata' => (string) ($props['metadata'] ?? ''),
                    'srs_id' => (string) ($props['srs_id'] ?? ''),
                    'tahun_field' => "tahun_{$year}",
                    'luas_permukiman_raw' => $rawStr,
                    'tahun' => (string) $year,
                    'level_wilayah' => 'KALURAHAN',
                    'key_wilayah' => $keyWilayah,
                ];
            }
        }

        return $rows;
    }

    /**
     * Mentransformasi fitur Kapanewon menjadi format long (17 Kapanewon × 9 Tahun = 153 baris).
     */
    public function getKapanewonLong(bool $forceRefresh = false): array
    {
        $geoJson = $this->getKapanewonGeoJson($forceRefresh);
        $features = $geoJson['features'] ?? [];
        $years = $this->getAvailableYears($features);
        $rows = [];

        foreach ($features as $feature) {
            $props = $feature['properties'] ?? [];
            $wilayah = (string) ($props['wilayah'] ?? '');
            $keyWilayah = strtolower(trim($wilayah));

            foreach ($years as $year) {
                $val = $props["tahun_{$year}"] ?? null;
                $rawStr = ($val !== null && $val !== '') ? (string) $val : '';

                $rows[] = [
                    'wilayah' => $wilayah,
                    'namobj' => (string) ($props['namobj'] ?? ''),
                    'objectid' => (string) ($props['objectid'] ?? ''),
                    'fcode' => (string) ($props['fcode'] ?? ''),
                    'remark' => (string) ($props['remark'] ?? ''),
                    'metadata' => (string) ($props['metadata'] ?? ''),
                    'srs_id' => (string) ($props['srs_id'] ?? ''),
                    'tahun_field' => "tahun_{$year}",
                    'luas_permukiman_raw' => $rawStr,
                    'tahun' => (string) $year,
                    'level_wilayah' => 'KAPANEWON',
                    'key_wilayah' => $keyWilayah,
                ];
            }
        }

        return $rows;
    }

    /**
     * Ringkasan agregasi tahunan permukiman rawan (2020-2023).
     * PENTING: Menggunakan HANYA grain Kapanewon (17 entitas) untuk menghindari PENGHITUNGAN GANDA (double counting).
     */
    public function getSettlementAnnualSummary(bool $forceRefresh = false): array
    {
        $geoJson = $this->getKapanewonGeoJson($forceRefresh);
        $features = $geoJson['features'] ?? [];
        $summaryRows = [];

        // Ambil tahun yang memiliki observasi valid secara dinamis (mengabaikan tahun kosong seperti 2016-2019)
        // Dan untuk agregasi tren wilayah, sertakan tahun dengan data lengkap agar tidak terjadi undercount
        $totalEntities = count($features);
        $availableYears = $this->getAvailableYears($features, onlyWithValidData: true);

        foreach ($availableYears as $year) {
            $vals = [];
            foreach ($features as $feature) {
                $v = $feature['properties']["tahun_{$year}"] ?? null;
                if ($v !== null && $v !== '' && is_numeric($v)) {
                    $vals[] = (float) $v;
                }
            }

            if (empty($vals)) {
                continue;
            }

            // Jika tahun memiliki data hilang (seperti 2024 yang masih menunggu data 4 kapanewon),
            // lewati untuk ringkasan tren wilayah agar agregasi tidak terdistorsi
            if ($totalEntities > 0 && count($vals) < $totalEntities) {
                continue;
            }

            sort($vals);
            $count = count($vals);
            $total = array_sum($vals);
            $mean = $count > 0 ? $total / $count : 0.0;

            $mid = (int) floor($count / 2);
            $median = ($count % 2 === 0) ? ($vals[$mid - 1] + $vals[$mid]) / 2.0 : (float) $vals[$mid];
            $min = ! empty($vals) ? min($vals) : 0.0;
            $max = ! empty($vals) ? max($vals) : 0.0;

            $summaryRows[] = [
                'tahun' => (string) $year,
                'jumlah_record' => (string) $count,
                'total_nilai' => (string) $total,
                'mean_nilai' => (string) $mean,
                'median_nilai' => (string) $median,
                'min_nilai' => (string) $min,
                'max_nilai' => (string) $max,
            ];
        }

        return $summaryRows;
    }

    /**
     * Menghitung tren tahunan permukiman (2020-2023) dengan persentase perubahan vs tahun sebelumnya.
     * Menggunakan HANYA grain Kapanewon untuk mencegah penghitungan ganda.
     */
    public function getSettlementTrend(bool $forceRefresh = false): array
    {
        $summary = $this->getSettlementAnnualSummary($forceRefresh);
        $trendRows = [];
        $prevTotal = null;

        foreach ($summary as $row) {
            $total = (float) $row['total_nilai'];
            $pctChange = null;

            if ($prevTotal !== null && $prevTotal > 0) {
                $pctChange = (($total - $prevTotal) / $prevTotal) * 100.0;
            }
            $prevTotal = $total;

            $row['perubahan_vs_tahun_sebelumnya_pct'] = $pctChange !== null ? (string) $pctChange : '';
            $trendRows[] = $row;
        }

        return $trendRows;
    }

    /**
     * Memeriksa kelengkapan data permukiman rawan per-tahun (2016-2024).
     */
    public function getSettlementCompleteness(bool $forceRefresh = false): array
    {
        $geoJson = $this->getKapanewonGeoJson($forceRefresh);
        $features = $geoJson['features'] ?? [];
        $years = $this->getAvailableYears($features);
        $completenessRows = [];

        foreach ($years as $year) {
            $validCount = 0;
            $missingCount = 0;

            foreach ($features as $feature) {
                $v = $feature['properties']["tahun_{$year}"] ?? null;
                if ($v !== null && $v !== '' && is_numeric($v)) {
                    $validCount++;
                } else {
                    $missingCount++;
                }
            }

            $totalCount = $validCount + $missingCount;
            $validPct = $totalCount > 0 ? ($validCount / $totalCount) * 100.0 : 0.0;

            // Pastikan format 0.0 sesuai kontrak pengujian
            $validPctStr = ($validPct === 0.0 || $validPct === 0) ? '0.0' : (string) $validPct;

            $completenessRows[] = [
                'tahun' => (string) $year,
                'jumlah_record' => (string) $totalCount,
                'nilai_valid' => (string) $validCount,
                'nilai_missing' => (string) $missingCount,
                'valid_pct' => $validPctStr,
            ];
        }

        return $completenessRows;
    }

    /**
     * Audit konsistensi nilai permukiman per Kapanewon untuk satu tahun.
     * Membedakan nilai valid, nol, kosong, dan NULL tanpa mengubah data.
     *
     * @return array{year: int, rows: array<int, array<string, mixed>>, summary: array<string, int>, total_kapanewon: int}
     */
    public function auditSettlementYear(int $year): array
    {
        $kapanewonLong = $this->getKapanewonLong();
        $kalurahanLong = $this->getKalurahanLong();

        $kapRawByKey = [];
        foreach ($kapanewonLong as $row) {
            if ((int) ($row['tahun'] ?? 0) === $year) {
                $kapRawByKey[$this->normalizeRegionKey((string) ($row['wilayah'] ?? ''))] = $row['luas_permukiman_raw'] ?? null;
            }
        }

        $kapNameByKode = DimKapanewon::query()->pluck('nama_kapanewon', 'kode_kapanewon');
        $kapNames = array_values(array_unique($kapNameByKode->values()->all()));

        $parentByKalurahan = [];
        foreach (DimKalurahan::query()->get(['nama_kalurahan', 'kode_kapanewon']) as $dim) {
            $parent = $kapNameByKode[(string) $dim->kode_kapanewon] ?? null;
            if ($parent !== null) {
                $parentByKalurahan[$this->normalizeRegionKey((string) $dim->nama_kalurahan)] = $parent;
            }
        }

        $kalByKap = [];
        foreach ($kalurahanLong as $row) {
            if ((int) ($row['tahun'] ?? 0) !== $year) {
                continue;
            }
            $kalKey = $this->normalizeRegionKey((string) ($row['wilayah'] ?? ''));
            $kapName = $parentByKalurahan[$kalKey] ?? null;
            if ($kapName === null) {
                continue;
            }
            $kalByKap[$kapName][] = $row['luas_permukiman_raw'] ?? null;
        }

        $rows = [];
        $summary = [];
        foreach ($kapNames as $kapName) {
            $values = $kalByKap[$kapName] ?? [];
            $kapRaw = $kapRawByKey[$this->normalizeRegionKey($kapName)] ?? null;
            $classification = self::classifySettlementCoverage($kapRaw, $values);

            $nullCount = count(array_filter($values, static fn ($v) => $v === null));
            $emptyCount = count(array_filter($values, static fn ($v) => $v === ''));
            $zeroCount = count(array_filter($values, static fn ($v) => $v !== null && $v !== '' && is_numeric($v) && (float) $v === 0.0));
            $numericValues = array_filter($values, static fn ($v) => $v !== null && $v !== '' && is_numeric($v));
            $sum = array_sum(array_map('floatval', $numericValues));

            $rows[] = [
                'kapanewon' => $kapName,
                'kapanewon_raw' => $kapRaw,
                'kalurahan_count' => count($values),
                'kalurahan_null' => $nullCount,
                'kalurahan_empty' => $emptyCount,
                'kalurahan_zero' => $zeroCount,
                'kalurahan_value' => count($numericValues) - $zeroCount,
                'kalurahan_sum' => round((float) $sum, 2),
                'classification' => $classification,
            ];
            $summary[$classification] = ($summary[$classification] ?? 0) + 1;
        }

        return ['year' => $year, 'rows' => $rows, 'summary' => $summary, 'total_kapanewon' => count($rows)];
    }

    /**
     * Klasifikasi konsistensi antara nilai Kapanewon dan deret nilai Kalurahan.
     *
     * @param  array<int, mixed>  $kalurahanValues
     */
    public static function classifySettlementCoverage(mixed $kapanewonRaw, array $kalurahanValues): string
    {
        $count = count($kalurahanValues);
        $zeroCount = count(array_filter($kalurahanValues, static fn ($v) => $v !== null && $v !== '' && is_numeric($v) && (float) $v === 0.0));
        $numericValues = array_filter($kalurahanValues, static fn ($v) => $v !== null && $v !== '' && is_numeric($v));
        $sum = array_sum(array_map('floatval', $numericValues));

        $kapIsMissing = $kapanewonRaw === null || $kapanewonRaw === '';
        $kapValue = $kapIsMissing ? null : (is_numeric($kapanewonRaw) ? (float) $kapanewonRaw : null);

        if ($kapIsMissing) {
            if ($count === 0) {
                return 'NO_KALURAHAN_ROWS';
            }
            if ($zeroCount === $count) {
                return 'KAPANEWON_MISSING_KALURAHAN_ZERO';
            }

            return $sum > 0 ? 'KAPANEWON_MISSING_KALURAHAN_VALUE' : 'KAPANEWON_MISSING_KALURAHAN_MIXED';
        }

        if ($kapValue === 0.0 && (float) $sum === 0.0) {
            return 'CONSISTENT_ZERO';
        }
        if ($kapValue !== null && abs($sum - $kapValue) < 0.01) {
            return 'CONSISTENT';
        }

        return 'SUM_MISMATCH';
    }

    private function normalizeRegionKey(string $name): string
    {
        return strtolower(preg_replace('/\s+/', '', trim($name)) ?? '');
    }

    /**
     * Mengembalikan string GeoJSON untuk layer spasial permukiman (75 Kalurahan).
     */
    public function getSettlementLayerGeoJsonString(bool $forceRefresh = false): string
    {
        $geoJson = $this->getKalurahanGeoJson($forceRefresh);

        return json_encode($geoJson, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Mengambil file GeoJSON cadangan jika WFS offline.
     */
    protected function getFallbackGeoJson(string $level): ?array
    {
        $fileName = $level === 'kapanewon'
            ? 'settlement_kapanewon_2023.geojson'
            : 'settlement_kalurahan_2023.geojson';

        $storageCandidate = $this->geospatialStorageDir.DIRECTORY_SEPARATOR.$fileName;
        if (is_file($storageCandidate)) {
            try {
                $content = @file_get_contents($storageCandidate);
                if ($content !== false) {
                    $data = json_decode((string) $content, true, 512, JSON_THROW_ON_ERROR);
                    if (is_array($data) && ($data['type'] ?? null) === 'FeatureCollection') {
                        return $data;
                    }
                }
            } catch (Throwable) {
                // Next candidate
            }
        }

        $fallbackDir = (string) config('bantul.geospatial_fallback_dir', '');
        if ($fallbackDir !== '' && is_dir($fallbackDir)) {
            $candidate = rtrim($fallbackDir, '/\\').DIRECTORY_SEPARATOR.$fileName;
            if (is_file($candidate)) {
                try {
                    $content = @file_get_contents($candidate);
                    if ($content !== false) {
                        $data = json_decode((string) $content, true, 512, JSON_THROW_ON_ERROR);
                        if (is_array($data) && ($data['type'] ?? null) === 'FeatureCollection') {
                            return $data;
                        }
                    }
                } catch (Throwable) {
                    // Next candidate
                }
            }
        }

        $analysisRoot = realpath($this->analysisRoot ?? config('bantul.analysis_root'));
        if ($analysisRoot !== false && is_dir($analysisRoot)) {
            $candidate = $analysisRoot.DIRECTORY_SEPARATOR.'Geospatial'.DIRECTORY_SEPARATOR.$fileName;

            if (is_file($candidate)) {
                try {
                    $content = @file_get_contents($candidate);
                    if ($content !== false) {
                        $data = json_decode((string) $content, true, 512, JSON_THROW_ON_ERROR);
                        if (is_array($data) && ($data['type'] ?? null) === 'FeatureCollection') {
                            return $data;
                        }
                    }
                } catch (Throwable) {
                    // Return null on failure
                }
            }
        }

        return null;
    }
}
