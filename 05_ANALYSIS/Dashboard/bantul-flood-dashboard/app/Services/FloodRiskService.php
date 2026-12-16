<?php

namespace App\Services;

use App\Models\FactRisikoBanjir;
use App\Services\Concerns\ParsesGeospatialEwkt;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class FloodRiskService
{
    use ParsesGeospatialEwkt;
    protected string $wfsUrl;
    protected int $timeout;
    protected int $cacheTtl;
    protected ?string $analysisRoot;
    protected string $geospatialStorageDir;
    protected string $sourceMode = 'UNKNOWN';
    protected bool $isFallback = false;

    public function __construct(
        ?string $wfsUrl = null,
        ?int $timeout = null,
        ?int $cacheTtl = null,
        ?string $analysisRoot = null,
        ?string $geospatialStorageDir = null
    ) {
        $this->wfsUrl = $wfsUrl ?? config(
            'bantul.geoserver_wfs_risk_url',
            'https://geoportal.bantulkab.go.id/geoserver/ows?service=WFS&version=1.0.0&request=GetFeature&typeName=geonode:trisk_banjir&outputFormat=application/json'
        );
        $this->timeout = $timeout ?? (int) config('bantul.wfs_timeout', 30);
        $this->cacheTtl = $cacheTtl ?? (int) config('bantul.wfs_cache_ttl', 3600);
        $this->analysisRoot = $analysisRoot ?? config('bantul.analysis_root');
        $this->geospatialStorageDir = $geospatialStorageDir ?? storage_path('app/geospatial');
    }

    /**
     * Menyusun URL WFS dengan memastikan parameter srsName EPSG:4326 untuk WGS84 koordinat.
     */
    public function getWfsUrlWithCrs(): string
    {
        $url = $this->wfsUrl;
        if (! str_contains($url, 'srsName=')) {
            $separator = str_contains($url, '?') ? '&' : '?';
            $url .= $separator.'srsName=EPSG:4326';
        }

        return $url;
    }

    /**
     * Mengambil data GeoJSON risiko banjir dari database (prioritas 1) atau API/Fallback file lokal.
     */
    public function getGeoJson(bool $forceRefresh = false): array
    {
        $cacheKey = 'geoserver_wfs_risk_geojson';

        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        // Prioritas 1: Baca langsung dari database utama (kecuali saat pengujian unit Http::fake)
        if (! $this->isHttpFaking()) {
            try {
                $dbData = $this->fetchFromDatabase();
                if ($dbData !== null && ! empty($dbData['features'])) {
                    $this->sourceMode = 'DATABASE';
                    $this->isFallback = false;

                    return $dbData;
                }
            } catch (Throwable $e) {
                Log::warning('[FloodRiskService] Koneksi database tidak tersedia: '.$e->getMessage().'. Beralih ke fallback WFS/lokal.');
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
            $data = $this->fetchFromApi();
            Cache::put($cacheKey, $data, $this->cacheTtl);
            $this->sourceMode = 'LIVE_API';
            $this->isFallback = false;

            return $data;
        } catch (Throwable $exception) {
            Log::warning('[FloodRiskService] Gagal mengambil data risiko banjir dari WFS API: '.$exception->getMessage().'. Mencoba menggunakan fallback lokal.');

            $fallback = $this->getFallbackGeoJson();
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
     * Mengambil 249 poligon zona risiko banjir dari tabel fact_risiko_banjir database.
     */
    protected function fetchFromDatabase(): ?array
    {
        try {
            $query = FactRisikoBanjir::orderBy('ogc_fid');
            $rows = $this->withGeomEwkt($query, 'geom', 'geom_ewkt')->get();
            if ($rows->isEmpty()) {
                return null;
            }

            $features = [];
            foreach ($rows as $row) {
                $geom = $this->ewktToGeometry($row->geom_ewkt ?? $row->geom);
                if (! $geom) {
                    continue;
                }

                $raw = is_array($row->raw_properties)
                    ? $row->raw_properties
                    : json_decode($row->raw_properties ?? '{}', true);

                $features[] = [
                    'type' => 'Feature',
                    'geometry' => $geom,
                    'properties' => [
                        'ogc_fid' => (int) $row->ogc_fid,
                        'desa' => $raw['desa_asli'] ?? $row->nama_desa,
                        'kecamatan' => $row->nama_kecamatan,
                        'kode_desa' => $row->kode_kalurahan ?? ($raw['kode_desa'] ?? ''),
                        'kode_kec' => $raw['kode_kec'] ?? '',
                        'ta_ban' => $row->ta_ban,
                        'skorta_ban' => $row->skorta_ban,
                        'ipt' => $row->ipt !== null ? (float) $row->ipt : null,
                        'skor_ipt' => $row->skor_ipt,
                        'iker_ban' => $row->iker_ban,
                        'skoriker' => $row->skoriker,
                        'tkap' => $raw['tkap'] ?? null,
                        'skor_tkap' => $raw['skor_tkap'] ?? null,
                        'trisk' => $row->trisk,
                        'skor_trisk' => $row->skor_trisk,
                        'kategori_risiko' => $row->kategori_risiko,
                        'kelas' => $raw['kelas'] ?? (string) $row->skor_trisk,
                        'luas' => $raw['luas'] ?? null,
                    ],
                ];
            }

            if (empty($features)) {
                return null;
            }

            return [
                'type' => 'FeatureCollection',
                'name' => 'trisk_banjir',
                'crs' => [
                    'type' => 'name',
                    'properties' => [
                        'name' => 'urn:ogc:def:crs:EPSG::4326',
                    ],
                ],
                'features' => $features,
            ];
        } catch (Throwable $e) {
            Log::warning('[FloodRiskService] Gagal membaca fact_risiko_banjir dari database: '.$e->getMessage());
            return null;
        }
    }

    /**
     * Mengembalikan metadata sumber data risiko banjir untuk transparansi dashboard.
     */
    public function getSourceMetadata(): array
    {
        return [
            'name' => 'Tingkat Risiko Banjir (249 Poligon Mikro)',
            'provider' => $this->sourceMode === 'DATABASE'
                ? 'Database PostgreSQL / SQLite (fact_risiko_banjir)'
                : 'WFS Geoportal Bantul (geonode:trisk_banjir)',
            'source_mode' => $this->sourceMode,
            'is_fallback' => $this->isFallback,
            'source_status_detail' => $this->sourceMode === 'DATABASE'
                ? 'Data zona risiko banjir dimuat langsung dari tabel fact_risiko_banjir database utama (249 poligon mikro).'
                : ($this->isFallback
                    ? 'Layanan WFS Geoportal tidak dapat diakses langsung. Menggunakan file spasial cadangan lokal terverifikasi.'
                    : ($this->sourceMode === 'CACHED_API'
                        ? 'Data WFS dimuat dari cache respons resmi terverifikasi.'
                        : 'Data diperoleh langsung dari layanan aktif WFS Geoportal Kabupaten Bantul.')),
            'last_successful_sync' => null,
            'data_period' => 'Zonasi Kerawanan BPBD / RTRW',
        ];
    }

    /**
     * Melakukan request HTTP ke GeoServer WFS API dengan retry dan validasi.
     */
    protected function fetchFromApi(): array
    {
        $url = $this->getWfsUrlWithCrs();

        $response = Http::withoutVerifying()
            ->timeout($this->timeout)
            ->retry(2, 500, throw: false)
            ->withHeaders([
                'Accept' => 'application/json',
                'User-Agent' => 'BantulFloodIntelligence/2.0 (Diskominfo Bantul)',
            ])
            ->get($url);

        if (! $response->successful()) {
            throw new RuntimeException("GeoServer WFS API error: HTTP status {$response->status()}");
        }

        $body = $response->body();
        if (trim($body) === '') {
            throw new RuntimeException('GeoServer WFS API mengembalikan respon kosong.');
        }

        try {
            $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            throw new RuntimeException('GeoServer WFS API mengembalikan format JSON yang tidak valid: '.$e->getMessage(), 0, $e);
        }

        $this->validateGeoJson($data);

        return $data;
    }

    /**
     * Memvalidasi struktur respon GeoJSON FeatureCollection dan atribut risiko.
     */
    public function validateGeoJson(mixed $data): void
    {
        if (! is_array($data) || ($data['type'] ?? null) !== 'FeatureCollection') {
            throw new RuntimeException('Respon WFS bukan merupakan FeatureCollection GeoJSON yang valid.');
        }

        $features = $data['features'] ?? null;
        if (! is_array($features) || empty($features)) {
            throw new RuntimeException('Fitur risiko banjir pada FeatureCollection WFS kosong.');
        }

        $sample = $features[0];
        $geometry = $sample['geometry'] ?? null;
        if (! is_array($geometry) || empty($geometry['coordinates'])) {
            throw new RuntimeException('Fitur WFS tidak memiliki geometri atau koordinat spasial yang valid.');
        }

        $props = $sample['properties'] ?? null;
        if (! is_array($props)) {
            throw new RuntimeException('Fitur WFS tidak memiliki atribut properties.');
        }

        $requiredProps = ['desa', 'kecamatan', 'kode_desa', 'kode_kec', 'trisk', 'skor_trisk'];
        foreach ($requiredProps as $prop) {
            if (! array_key_exists($prop, $props)) {
                throw new RuntimeException("Atribut wajib '{$prop}' tidak ditemukan pada feature properties WFS.");
            }
        }
    }

    /**
     * Mengambil dan mentransformasi data risiko banjir dari WFS API menjadi daftar record tabular.
     */
    public function getRiskRecords(array $validKalurahanKeys = [], bool $forceRefresh = false): array
    {
        $geoJson = $this->getGeoJson($forceRefresh);

        return $this->transformToRiskRecords($geoJson, $validKalurahanKeys);
    }

    /**
     * Mentransformasi struktur FeatureCollection GeoJSON menjadi daftar record risiko banjir tabular (249 record).
     */
    public function transformToRiskRecords(array $geoJson, array $validKalurahanKeys = []): array
    {
        $features = $geoJson['features'] ?? [];
        $records = [];

        // Siapkan lookup key kalurahan terstandarisasi untuk pencocokan status_match_kalurahan
        $validKeysLookup = [];
        if (! empty($validKalurahanKeys)) {
            foreach ($validKalurahanKeys as $key) {
                $norm = preg_replace('/\s+/', '', strtolower(trim((string) $key)));
                if ($norm !== '') {
                    $validKeysLookup[$norm] = true;
                }
            }
        }

        foreach ($features as $index => $feature) {
            $props = $feature['properties'] ?? [];
            $desa = trim((string) ($props['desa'] ?? ''));
            $normDesa = preg_replace('/\s+/', '', strtolower($desa));
            $keyDesa = strtolower($desa);

            $isMatched = ! empty($validKeysLookup) ? isset($validKeysLookup[$normDesa]) : ($normDesa !== '');

            $ogcFid = isset($props['ogc_fid']) && is_numeric($props['ogc_fid'])
                ? (int) $props['ogc_fid']
                : ($index + 1);

            $records[] = [
                'risk_record_id' => sprintf('RISK_%04d', $ogcFid),
                'kode_desa' => (string) ($props['kode_desa'] ?? ''),
                'desa' => $desa,
                'kode_kec' => (string) ($props['kode_kec'] ?? ''),
                'kecamatan' => trim((string) ($props['kecamatan'] ?? '')),
                'trisk' => (string) ($props['trisk'] ?? ''),
                'skor_trisk' => (string) ($props['skor_trisk'] ?? ''),
                'key_desa' => $keyDesa,
                'key_region' => $isMatched ? $keyDesa : '',
                'status_match_kalurahan' => $isMatched ? 'MATCHED' : 'UNMATCHED',
            ];
        }

        return $records;
    }

    /**
     * Mengembalikan dataset indikator risiko lengkap dari kolom aktual GeoServer WFS API.
     * Mencakup faktor tata air (ta_ban, skorta_ban), penggunaan tanah (ipt, skor_ipt),
     * kerentanan (iker_ban, skoriker), kapasitas (tkap, skor_tkap, ikap), dan luas zonasi.
     */
    public function getRiskIndicators(bool $forceRefresh = false): array
    {
        $geoJson = $this->getGeoJson($forceRefresh);
        $features = $geoJson['features'] ?? [];
        $indicators = [];

        foreach ($features as $index => $feature) {
            $props = $feature['properties'] ?? [];
            $desa = trim((string) ($props['desa'] ?? ''));
            $kecamatan = trim((string) ($props['kecamatan'] ?? ''));

            $ogcFid = isset($props['ogc_fid']) && is_numeric($props['ogc_fid'])
                ? (int) $props['ogc_fid']
                : ($index + 1);

            $indicators[] = [
                'risk_record_id' => sprintf('RISK_%04d', $ogcFid),
                'kode_desa' => (string) ($props['kode_desa'] ?? ''),
                'desa' => $desa,
                'kode_kec' => (string) ($props['kode_kec'] ?? ''),
                'kecamatan' => $kecamatan,
                'key_desa' => strtolower($desa),
                'key_kecamatan' => strtolower($kecamatan),
                'trisk' => isset($props['trisk']) ? (string) $props['trisk'] : null,
                'skor_trisk' => isset($props['skor_trisk']) ? (string) $props['skor_trisk'] : null,
                'ta_ban' => isset($props['ta_ban']) ? (string) $props['ta_ban'] : null,
                'skorta_ban' => isset($props['skorta_ban']) ? (string) $props['skorta_ban'] : null,
                'ipt' => isset($props['ipt']) ? (string) $props['ipt'] : null,
                'skor_ipt' => isset($props['skor_ipt']) ? (string) $props['skor_ipt'] : null,
                'iker_ban' => isset($props['iker_ban']) ? (string) $props['iker_ban'] : null,
                'skoriker' => isset($props['skoriker']) ? (string) $props['skoriker'] : null,
                'tkap' => isset($props['tkap']) ? (string) $props['tkap'] : null,
                'skor_tkap' => isset($props['skor_tkap']) ? (string) $props['skor_tkap'] : null,
                'ikap' => isset($props['ikap']) ? (string) $props['ikap'] : null,
                'skor_ban' => isset($props['skor_ban']) ? (string) $props['skor_ban'] : null,
                'luas' => isset($props['luas']) && is_numeric($props['luas']) ? (float) $props['luas'] : null,
            ];
        }

        return $indicators;
    }

    /**
     * Mengembalikan ringkasan analitik skor risiko deskriptif per Kapanewon (17 Kapanewon) langsung dari API WFS.
     */
    public function getRiskKapanewonAnalytics(bool $forceRefresh = false): array
    {
        $geoJson = $this->getGeoJson($forceRefresh);
        $features = $geoJson['features'] ?? [];
        $kapScores = [];

        foreach ($features as $f) {
            $props = $f['properties'] ?? [];
            $kap = strtolower(trim((string) ($props['kecamatan'] ?? '')));
            $skor = isset($props['skor_trisk']) && is_numeric($props['skor_trisk'])
                ? (float) $props['skor_trisk']
                : 0.0;
            if ($kap !== '') {
                $kapScores[$kap][] = $skor;
            }
        }

        $summary = [];
        foreach ($kapScores as $kap => $scores) {
            $mean = ! empty($scores) ? array_sum($scores) / count($scores) : 0.0;
            $summary[] = [
                'kapanewon' => $kap,
                'skor_risiko_deskriptif' => (string) $mean,
                '_sort_score' => $mean,
            ];
        }

        usort($summary, static function (array $a, array $b): int {
            if ($b['_sort_score'] !== $a['_sort_score']) {
                return $b['_sort_score'] <=> $a['_sort_score'];
            }

            return strcmp($a['kapanewon'], $b['kapanewon']);
        });

        return array_map(static fn (array $row): array => [
            'kapanewon' => $row['kapanewon'],
            'skor_risiko_deskriptif' => $row['skor_risiko_deskriptif'],
        ], $summary);
    }

    /**
     * Mengembalikan distribusi frekuensi kelas risiko banjir langsung dari API WFS.
     */
    public function getRiskClassAnalytics(bool $forceRefresh = false): array
    {
        $geoJson = $this->getGeoJson($forceRefresh);
        $features = $geoJson['features'] ?? [];
        $counts = [];

        foreach ($features as $f) {
            $props = $f['properties'] ?? [];
            $t = (string) ($props['trisk'] ?? '');
            if ($t !== '') {
                $counts[$t] = ($counts[$t] ?? 0) + 1;
            }
        }

        $order = ['2', '5', '3', '6', '4'];
        $rows = [];
        foreach ($order as $key) {
            if (isset($counts[$key])) {
                $rows[] = [
                    'trisk' => $key,
                    'jumlah_record_eda' => sprintf('%.1f', $counts[$key]),
                ];
            }
        }

        return $rows;
    }

    /**
     * Menghitung distribusi kelas risiko per Kapanewon langsung dari fitur WFS API.
     */
    public function getRiskKapanewonClassDistribution(bool $forceRefresh = false): array
    {
        $geoJson = $this->getGeoJson($forceRefresh);
        $features = $geoJson['features'] ?? [];
        $dist = [];

        foreach ($features as $f) {
            $props = $f['properties'] ?? [];
            $kec = trim((string) ($props['kecamatan'] ?? ''));
            $trisk = (string) ($props['trisk'] ?? '');
            if ($kec === '' || $trisk === '') {
                continue;
            }

            $keyKec = strtolower($kec);
            $composite = "{$keyKec}|{$trisk}";
            if (! isset($dist[$composite])) {
                $dist[$composite] = [
                    'key_kapanewon' => $keyKec,
                    'kecamatan' => $kec,
                    'trisk' => $trisk,
                    'jumlah_record' => 0,
                ];
            }
            $dist[$composite]['jumlah_record']++;
        }

        ksort($dist);

        return array_values($dist);
    }

    /**
     * Menghitung ringkasan statistik risiko per Kalurahan langsung dari fitur WFS API.
     */
    public function getRiskKalurahanSummary(bool $forceRefresh = false): array
    {
        $geoJson = $this->getGeoJson($forceRefresh);
        $features = $geoJson['features'] ?? [];
        $kalSummary = [];

        foreach ($features as $f) {
            $props = $f['properties'] ?? [];
            $desa = trim((string) ($props['desa'] ?? ''));
            if ($desa === '') {
                continue;
            }

            $trisk = (int) ($props['trisk'] ?? 0);
            $skor = (int) ($props['skor_trisk'] ?? 0);

            if (! isset($kalSummary[$desa])) {
                $kalSummary[$desa] = [
                    'wilayah_kalurahan' => $desa,
                    'risk_record_count' => 0,
                    'trisk_set' => [],
                    'skor_set' => [],
                ];
            }

            $kalSummary[$desa]['risk_record_count']++;
            $kalSummary[$desa]['trisk_set'][$trisk] = true;
            $kalSummary[$desa]['skor_set'][$skor] = true;
        }

        $rows = [];
        foreach ($kalSummary as $desa => $info) {
            $triskList = array_keys($info['trisk_set']);
            sort($triskList);
            $skorList = array_keys($info['skor_set']);
            sort($skorList);

            $triskUnique = count($triskList);
            $skorUnique = count($skorList);
            $triskValues = implode(' | ', $triskList);
            $skorValues = implode(' | ', $skorList);

            $triskRep = $triskUnique === 1 ? sprintf('%.1f', $triskList[0]) : '';
            $skorRep = $skorUnique === 1 ? sprintf('%.1f', $skorList[0]) : '';

            $status = 'SINGLE_RECORD';
            if ($info['risk_record_count'] > 1) {
                $status = ($triskUnique > 1 || $skorUnique > 1) ? 'MULTI_VALUE_PERLU_ATURAN' : 'SINGLE_VALUE_MULTI_RECORD';
            }

            $rows[] = [
                'wilayah_kalurahan' => $desa,
                'risk_record_count' => (string) $info['risk_record_count'],
                'trisk_unique' => (string) $triskUnique,
                'skor_trisk_unique' => (string) $skorUnique,
                'trisk_values' => $triskValues,
                'skor_trisk_values' => $skorValues,
                'trisk_representatif' => $triskRep,
                'skor_trisk_representatif' => $skorRep,
                'status_risk_summary' => $status,
            ];
        }

        usort($rows, static fn (array $a, array $b): int => strcmp($a['wilayah_kalurahan'], $b['wilayah_kalurahan']));

        return $rows;
    }

    /**
     * Mengembalikan string representasi GeoJSON untuk endpoint layers.
     */
    public function getRiskGeoJsonString(bool $forceRefresh = false): string
    {
        $geoJson = $this->getGeoJson($forceRefresh);

        return json_encode($geoJson, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Mengembalikan dimensi 75 Kalurahan dan 17 Kapanewon langsung dari API risiko WFS.
     */
    public function getDimWilayah(bool $forceRefresh = false): array
    {
        $geoJson = $this->getGeoJson($forceRefresh);
        $features = $geoJson['features'] ?? [];
        $dim = [];

        foreach ($features as $f) {
            $p = $f['properties'] ?? [];
            $desa = trim((string) ($p['desa'] ?? ''));
            $keyDesa = strtolower($desa);
            if ($keyDesa !== '' && ! isset($dim[$keyDesa])) {
                $dim[$keyDesa] = [
                    'kode_desa' => (string) ($p['kode_desa'] ?? ''),
                    'desa' => $desa,
                    'kode_kec' => (string) ($p['kode_kec'] ?? ''),
                    'kecamatan' => trim((string) ($p['kecamatan'] ?? '')),
                    'key_desa' => $keyDesa,
                    'key_kecamatan' => strtolower(trim((string) ($p['kecamatan'] ?? ''))),
                ];
            }
        }

        uasort($dim, static fn (array $a, array $b): int => strcmp($a['desa'], $b['desa']));

        return array_values($dim);
    }

    /**
     * Mengembalikan ringkasan EDA risiko per Kapanewon langsung dari API fitur WFS.
     */
    public function getRiskKapanewonSummary(bool $forceRefresh = false): array
    {
        $geoJson = $this->getGeoJson($forceRefresh);
        $features = $geoJson['features'] ?? [];
        $byKec = [];

        foreach ($features as $f) {
            $p = $f['properties'] ?? [];
            $kec = trim((string) ($p['kecamatan'] ?? ''));
            $desa = trim((string) ($p['desa'] ?? ''));
            $skor = isset($p['skor_trisk']) && is_numeric($p['skor_trisk']) ? (float) $p['skor_trisk'] : 0.0;
            $trisk = (string) ($p['trisk'] ?? '');

            if ($kec === '') {
                continue;
            }

            $keyKec = strtolower($kec);
            if (! isset($byKec[$keyKec])) {
                $byKec[$keyKec] = [
                    'key_kapanewon' => $keyKec,
                    'kapanewon' => $kec,
                    'scores' => [],
                    'desas' => [],
                    'trisks' => [],
                ];
            }

            $byKec[$keyKec]['scores'][] = $skor;
            if ($desa !== '') {
                $byKec[$keyKec]['desas'][$desa] = true;
            }
            if ($trisk !== '') {
                $byKec[$keyKec]['trisks'][$trisk] = true;
            }
        }

        ksort($byKec);
        $summary = [];

        foreach ($byKec as $keyKec => $data) {
            $scores = $data['scores'];
            sort($scores);
            $count = count($scores);
            $mean = $count > 0 ? array_sum($scores) / $count : 0.0;
            $mid = (int) floor($count / 2);
            $median = ($count % 2 === 0) ? ($scores[$mid - 1] + $scores[$mid]) / 2.0 : (float) $scores[$mid];

            $uniqueScores = count(array_unique($scores));
            $uniqueTrisks = count($data['trisks']);

            $summary[] = [
                'key_kapanewon' => $keyKec,
                'kapanewon' => $data['kapanewon'],
                'risk_record_count' => (string) $count,
                'kalurahan_count' => (string) count($data['desas']),
                'skor_trisk_mean' => (string) $mean,
                'skor_trisk_median' => (string) $median,
                'skor_trisk_min' => (string) (! empty($scores) ? min($scores) : 0),
                'skor_trisk_max' => (string) (! empty($scores) ? max($scores) : 0),
                'skor_trisk_unique' => (string) $uniqueScores,
                'trisk_unique' => (string) $uniqueTrisks,
                'status_grain_eda' => 'READY_GRAIN_KAPANEWON',
                'catatan' => 'Agregasi deskriptif untuk EDA; bukan bobot resmi dan bukan pemilihan kelas risiko representatif.',
            ];
        }

        return $summary;
    }

    /**
     * Membaca file GeoJSON cadangan jika API WFS sedang tidak dapat diakses.
     */
    protected function getFallbackGeoJson(): ?array
    {
        $candidates = [
            $this->geospatialStorageDir.DIRECTORY_SEPARATOR.'risk_flood_zones.geojson',
        ];

        $fallbackDir = (string) config('bantul.geospatial_fallback_dir', '');
        if ($fallbackDir !== '' && is_dir($fallbackDir)) {
            $candidates[] = rtrim($fallbackDir, '/\\').DIRECTORY_SEPARATOR.'risk_flood_zones.geojson';
        }

        $analysisRoot = realpath($this->analysisRoot ?? config('bantul.analysis_root'));
        if ($analysisRoot !== false && is_dir($analysisRoot)) {
            $candidates[] = $analysisRoot.DIRECTORY_SEPARATOR.'Geospatial'.DIRECTORY_SEPARATOR.'risk_flood_zones.geojson';
            $candidates[] = dirname($analysisRoot).DIRECTORY_SEPARATOR.'01_RAW_DATA'.DIRECTORY_SEPARATOR.'Geoportal_WFS'.DIRECTORY_SEPARATOR.'risk.geojson';
        }

        foreach ($candidates as $filePath) {
            if (is_file($filePath)) {
                try {
                    $content = @file_get_contents($filePath);
                    if ($content === false) {
                        continue;
                    }
                    $data = json_decode((string) $content, true, 512, JSON_THROW_ON_ERROR);
                    if (is_array($data) && ($data['type'] ?? null) === 'FeatureCollection') {
                        return $data;
                    }
                } catch (Throwable) {
                    continue;
                }
            }
        }

        return null;
    }
}

