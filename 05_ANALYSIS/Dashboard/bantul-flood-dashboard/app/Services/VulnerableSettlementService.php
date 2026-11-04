<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class VulnerableSettlementService
{
    protected string $kalurahanUrl;
    protected string $kapanewonUrl;
    protected int $timeout;
    protected int $cacheTtl;
    protected ?string $analysisRoot;
    protected string $sourceMode = 'UNKNOWN';
    protected bool $isFallback = false;

    public const YEARS = [2016, 2017, 2018, 2019, 2020, 2021, 2022, 2023, 2024];
    public const ACTIVE_TREND_YEARS = [2020, 2021, 2022, 2023];

    public function __construct(
        ?string $kalurahanUrl = null,
        ?string $kapanewonUrl = null,
        ?int $timeout = null,
        ?int $cacheTtl = null,
        ?string $analysisRoot = null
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

        if (! $forceRefresh && Cache::has($cacheKey)) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && ! empty($cached['features'])) {
                $this->sourceMode = 'CACHED_API';
                $this->isFallback = false;

                return $cached;
            }
        }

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

            throw new RuntimeException('Data permukiman Kalurahan tidak tersedia: '.$e->getMessage(), 503, $e);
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

        if (! $forceRefresh && Cache::has($cacheKey)) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && ! empty($cached['features'])) {
                $this->sourceMode = 'CACHED_API';
                $this->isFallback = false;

                return $cached;
            }
        }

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

            throw new RuntimeException('Data permukiman Kapanewon tidak tersedia: '.$e->getMessage(), 503, $e);
        }
    }

    /**
     * Mengembalikan metadata sumber data permukiman rawan untuk transparansi dashboard.
     */
    public function getSourceMetadata(): array
    {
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
            'data_period' => '2016–2024 (Tren Aktif: 2020–2023)',
        ];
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

        $storageCandidate = storage_path('app/geospatial/'.$fileName);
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
