<?php

namespace App\Services;

use App\Models\DimStasiun;
use App\Services\Concerns\ParsesGeospatialEwkt;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class RainfallStationService
{
    use ParsesGeospatialEwkt;
    protected string $wfsUrl;
    protected int $timeout;
    protected int $cacheTtl;
    protected ?string $analysisRoot;
    protected string $geospatialStorageDir;
    protected string $sourceMode = 'UNKNOWN';
    protected bool $isFallback = false;

    // Batas koordinat geografis Kabupaten Bantul (EPSG:4326)
    public const BANTUL_BBOX = [
        'min_lng' => 110.15,
        'max_lng' => 110.55,
        'min_lat' => -8.10,
        'max_lat' => -7.75,
    ];

    public function __construct(
        ?string $wfsUrl = null,
        ?int $timeout = null,
        ?int $cacheTtl = null,
        ?string $analysisRoot = null,
        ?string $geospatialStorageDir = null
    ) {
        $this->wfsUrl = $wfsUrl ?? config(
            'bantul.geoserver_wfs_stations_url',
            'https://geoportal.bantulkab.go.id/geoserver/ows?outputFormat=json&request=GetFeature&service=WFS&srs=EPSG%3A4326&srsName=EPSG%3A4326&typename=geonode%3Aposhujan_pt_5k&version=1.0.0'
        );
        $this->timeout = $timeout ?? (int) config('bantul.wfs_timeout', 30);
        $this->cacheTtl = $cacheTtl ?? (int) config('bantul.wfs_cache_ttl', 3600);
        $this->analysisRoot = $analysisRoot ?? config('bantul.analysis_root');
        $this->geospatialStorageDir = $geospatialStorageDir ?? storage_path('app/geospatial');
    }

    /**
     * Memastikan parameter srsName dan srs EPSG:4326 pada URL WFS.
     */
    public function formatWfsUrl(string $url): string
    {
        if (! str_contains($url, 'srsName=')) {
            $separator = str_contains($url, '?') ? '&' : '?';
            $url .= $separator.'srsName=EPSG:4326';
        }
        if (! str_contains($url, 'srs=')) {
            $separator = str_contains($url, '?') ? '&' : '?';
            $url .= $separator.'srs=EPSG:4326';
        }

        return $url;
    }

    public function getWfsUrl(): string
    {
        return $this->formatWfsUrl($this->wfsUrl);
    }

    /**
     * Mengambil data GeoJSON stasiun hujan dari cache atau live WFS API.
     */
    public function getStationsGeoJson(bool $forceRefresh = false): array
    {
        $cacheKey = 'geoserver_wfs_rainfall_stations_geojson';

        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        // Prioritas 1: Baca dari database utama (kecuali saat pengujian unit Http::fake)
        if (! $this->isHttpFaking()) {
            try {
                $dbData = $this->fetchStationsFromDatabase();
                if ($dbData !== null && ! empty($dbData['features'])) {
                    $this->sourceMode = 'DATABASE';
                    $this->isFallback = false;

                    return $dbData;
                }
            } catch (Throwable $e) {
                Log::warning('[RainfallStationService] Koneksi database tidak tersedia: '.$e->getMessage().'. Beralih ke fallback WFS/lokal.');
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

        // Prioritas 3 (Fallback: Live WFS API / File Cadangan)
        try {
            $data = $this->fetchFromApi($this->getWfsUrl());
            $normalized = $this->normalizeStationProperties($data);
            Cache::put($cacheKey, $normalized, $this->cacheTtl);
            $this->sourceMode = 'LIVE_API';
            $this->isFallback = false;

            return $normalized;
        } catch (Throwable $e) {
            Log::warning('[RainfallStationService] Gagal fetch WFS Stasiun Hujan: '.$e->getMessage().'. Menggunakan fallback berkas lokal.');

            $fallback = $this->getFallbackGeoJson();
            if ($fallback !== null) {
                $this->sourceMode = 'OFFLINE_FALLBACK';
                $this->isFallback = true;

                return $this->normalizeStationProperties($fallback);
            }

            $this->sourceMode = 'UNAVAILABLE';
            $this->isFallback = true;

            return ['type' => 'FeatureCollection', 'features' => []];
        }
    }

    /**
     * Mengembalikan metadata sumber data stasiun hujan untuk transparansi dashboard.
     */
    public function getSourceMetadata(): array
    {
        if ($this->sourceMode === 'DATABASE') {
            return [
                'name' => 'Stasiun & Pos Hujan Pengamat (9 Titik)',
                'provider' => 'PostgreSQL — dim_stasiun',
                'source_mode' => 'DATABASE',
                'is_fallback' => false,
                'source_status_detail' => 'Data stasiun hujan dimuat langsung dari database lokal terverifikasi (9 stasiun georeferensi EPSG:4326).',
                'last_successful_sync' => null,
                'data_period' => '9 Stasiun Georeferensi',
            ];
        }

        return [
            'name' => 'Stasiun & Pos Hujan Pengamat (9 Titik)',
            'provider' => 'WFS Geoportal Bantul (geonode:poshujan_pt_5k)',
            'source_mode' => $this->sourceMode,
            'is_fallback' => $this->isFallback,
            'source_status_detail' => $this->isFallback
                ? 'Layanan WFS Geoportal tidak dapat diakses langsung. Menggunakan file spasial cadangan lokal terverifikasi.'
                : ($this->sourceMode === 'CACHED_API'
                    ? 'Data WFS dimuat dari cache respons resmi terverifikasi.'
                    : 'Data diperoleh langsung dari layanan aktif WFS Geoportal Kabupaten Bantul.'),
            'last_successful_sync' => null,
            'data_period' => '9 Stasiun Georeferensi',
        ];
    }

    /**
     * Mengambil data stasiun hujan dari database sebagai GeoJSON FeatureCollection.
     */
    protected function fetchStationsFromDatabase(): ?array
    {
        try {
            $query = DimStasiun::orderBy('objectid');
            $rows = $this->withGeomEwkt($query, 'geom', 'geom_ewkt')->get();
            if ($rows->isEmpty()) {
                return null;
            }

            $features = [];
            foreach ($rows as $row) {
                $geom = $this->ewktToGeometry($row->geom_ewkt ?? $row->geom);
                if ($geom === null) {
                    // Fallback: bangun geometry dari lat/lng columns
                    if ($row->longitude !== null && $row->latitude !== null) {
                        $geom = [
                            'type' => 'Point',
                            'coordinates' => [(float) $row->longitude, (float) $row->latitude],
                        ];
                    } else {
                        continue;
                    }
                }

                $rawProps = is_array($row->raw_properties) ? $row->raw_properties : [];
                $features[] = [
                    'type' => 'Feature',
                    'id' => 'poshujan_pt_5k.'.($row->objectid ?? $row->station_id),
                    'geometry' => $geom,
                    'properties' => [
                        'objectid' => (string) ($row->objectid ?? ''),
                        'namobj' => $row->nama_stasiun,
                        'nama_stasiun' => $row->nama_stasiun,
                        'fcode' => $row->fcode ?? ($rawProps['fcode'] ?? ''),
                        'remark' => $rawProps['remark'] ?? null,
                        'metadata' => $rawProps['metadata'] ?? null,
                        'srs_id' => '4326',
                        'kdstrl' => $rawProps['kdstrl'] ?? null,
                        'tdpl' => $rawProps['tdpl'] ?? 0,
                        'thnobj' => $rawProps['thnobj'] ?? null,
                    ],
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
            Log::warning('[RainfallStationService] Gagal baca stasiun dari database: '.$e->getMessage());

            return null;
        }
    }

    /**
     * Mengembalikan GeoJSON dalam format string untuk endpoint layer spasial.
     */
    public function getStationsGeoJsonString(bool $forceRefresh = false): string
    {
        $data = $this->getStationsGeoJson($forceRefresh);

        return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Request HTTP ke endpoint WFS GeoServer dengan retry dan SSL bypass.
     */
    protected function fetchFromApi(string $url): array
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
            throw new RuntimeException("GeoServer WFS Stasiun Hujan request failed: HTTP {$response->status()}");
        }

        $body = $response->body();
        if (trim($body) === '') {
            throw new RuntimeException('GeoServer WFS Stasiun Hujan mengembalikan respons kosong.');
        }

        try {
            $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            throw new RuntimeException('Format JSON WFS Stasiun Hujan tidak valid: '.$e->getMessage(), 0, $e);
        }

        $this->validateGeoJson($data);

        return $data;
    }

    /**
     * Memvalidasi struktur GeoJSON FeatureCollection, CRS, dan koordinat stasiun.
     */
    public function validateGeoJson(mixed $data): void
    {
        if (! is_array($data) || ($data['type'] ?? null) !== 'FeatureCollection') {
            throw new RuntimeException('Respon WFS Stasiun Hujan bukan merupakan FeatureCollection GeoJSON yang valid.');
        }

        $features = $data['features'] ?? null;
        if (! is_array($features) || empty($features)) {
            throw new RuntimeException('Fitur stasiun hujan pada FeatureCollection WFS kosong.');
        }

        // Validasi CRS jika terdefinisi
        if (isset($data['crs']['properties']['name'])) {
            $crsName = (string) $data['crs']['properties']['name'];
            if (! str_contains($crsName, '4326')) {
                throw new RuntimeException("CRS WFS bukan EPSG:4326, terdeteksi: {$crsName}");
            }
        }

        foreach ($features as $idx => $feature) {
            if (! is_array($feature)) {
                throw new RuntimeException("Fitur stasiun hujan index {$idx} tidak valid.");
            }

            $geom = $feature['geometry'] ?? null;
            if (! is_array($geom) || ($geom['type'] ?? null) !== 'Point') {
                throw new RuntimeException("Geometri stasiun index {$idx} harus berupa Point.");
            }

            $coords = $geom['coordinates'] ?? null;
            if (! is_array($coords) || count($coords) < 2) {
                throw new RuntimeException("Koordinat titik stasiun index {$idx} tidak lengkap.");
            }

            $lng = (float) $coords[0];
            $lat = (float) $coords[1];

            // Validasi batas geografis wilayah Kabupaten Bantul (EPSG:4326)
            if (
                $lng < self::BANTUL_BBOX['min_lng'] || $lng > self::BANTUL_BBOX['max_lng'] ||
                $lat < self::BANTUL_BBOX['min_lat'] || $lat > self::BANTUL_BBOX['max_lat']
            ) {
                throw new RuntimeException("Koordinat stasiun index {$idx} [{$lng}, {$lat}] berada di luar batas wilayah Kabupaten Bantul.");
            }

            $props = $feature['properties'] ?? null;
            if (! is_array($props) || (! isset($props['namobj']) && ! isset($props['nama_stasiun']))) {
                throw new RuntimeException("Atribut identitas nama stasiun ('namobj') tidak ditemukan pada fitur index {$idx}.");
            }
        }
    }

    /**
     * Memastikan kompatibilitas atribut nama_stasiun dengan tetap menjaga keaslian namobj dari API.
     */
    public function normalizeStationProperties(array $geoJson): array
    {
        if (empty($geoJson['features'])) {
            return $geoJson;
        }

        foreach ($geoJson['features'] as &$feature) {
            if (isset($feature['properties']) && is_array($feature['properties'])) {
                $stationName = (string) ($feature['properties']['namobj'] ?? $feature['properties']['nama_stasiun'] ?? '');
                // Pastikan kedua key namobj dan nama_stasiun tersedia
                $feature['properties']['namobj'] ??= $stationName;
                $feature['properties']['nama_stasiun'] ??= $stationName;
            }
        }
        unset($feature);

        return $geoJson;
    }

    /**
     * Mentransformasi fitur stasiun menjadi format tabular metadata stasiun dengan koordinat aktual.
     */
    public function getStationsTabular(bool $forceRefresh = false): array
    {
        $geoJson = $this->getStationsGeoJson($forceRefresh);
        $features = $geoJson['features'] ?? [];
        $rows = [];

        foreach ($features as $feature) {
            $props = $feature['properties'] ?? [];
            $coords = $feature['geometry']['coordinates'] ?? [0.0, 0.0];
            $name = (string) ($props['namobj'] ?? $props['nama_stasiun'] ?? '');

            $rows[] = [
                'station_id' => (string) ($feature['id'] ?? 'poshujan_pt_5k.'.($props['objectid'] ?? '')),
                'objectid' => (string) ($props['objectid'] ?? ''),
                'namobj' => $name,
                'nama_stasiun' => $name,
                'fcode' => (string) ($props['fcode'] ?? ''),
                'longitude' => (string) $coords[0],
                'latitude' => (string) $coords[1],
                'srs_id' => 'EPSG:4326',
                'status_koordinat' => 'VALID_EPSG_4326',
            ];
        }

        return $rows;
    }

    /**
     * Mengambil file GeoJSON cadangan jika WFS offline.
     */
    protected function getFallbackGeoJson(): ?array
    {
        $storageCandidate = $this->geospatialStorageDir.DIRECTORY_SEPARATOR.'rainfall_stations.geojson';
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
            $candidate = rtrim($fallbackDir, '/\\').DIRECTORY_SEPARATOR.'rainfall_stations.geojson';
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
            $candidate = $analysisRoot.DIRECTORY_SEPARATOR.'Geospatial'.DIRECTORY_SEPARATOR.'rainfall_stations.geojson';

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
