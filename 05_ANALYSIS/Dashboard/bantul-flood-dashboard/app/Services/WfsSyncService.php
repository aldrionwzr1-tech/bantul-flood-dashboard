<?php

namespace App\Services;

use App\Models\DimKalurahan;
use App\Models\DimKapanewon;
use App\Models\DimStasiun;
use App\Models\FactCurahHujan;
use App\Models\FactPermukimanRawan;
use App\Models\FactRisikoBanjir;
use App\Models\WfsSyncLog;
use App\Services\Concerns\ParsesGeospatialEwkt;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

class WfsSyncService
{
    use ParsesGeospatialEwkt;

    public const LOCK_KEY = 'bantul_wfs_sync_lock';
    public const LOCK_TTL_SECONDS = 300;
    public const DEFAULT_TIMEOUT_SECONDS = 60;
    public const DEFAULT_TOTAL_TIMEOUT_SECONDS = 240;
    public const DEFAULT_MAX_ATTEMPTS = 2; // 1 awal + 1 retry (maks 2 percobaan)

    protected const KAPANEWON_MAP = [
        'Srandakan'     => '3402010',
        'Sanden'        => '3402020',
        'Kretek'        => '3402030',
        'Pundong'       => '3402040',
        'Bambanglipuro' => '3402050',
        'Pandak'        => '3402060',
        'Bantul'        => '3402070',
        'Imogiri'       => '3402080',
        'Dlingo'        => '3402090',
        'Pleret'        => '3402100',
        'Piyungan'      => '3402110',
        'Banguntapan'   => '3402120',
        'Sewon'         => '3402130',
        'Kasihan'       => '3402140',
        'Pajangan'      => '3402150',
        'Sedayu'        => '3402160',
        'Jetis'         => '3402170',
    ];

    protected const TOPONYM_MAP = [
        'karang tengah' => 'Karangtengah',
        'karangtengah'  => 'Karangtengah',
        'sumber agung'  => 'Sumberagung',
        'sumberagung'   => 'Sumberagung',
        'kebon agung'   => 'Kebonagung',
        'kebonagung'    => 'Kebonagung',
    ];

    protected string $geospatialDir;
    protected ?string $connection;

    public function __construct(?string $geospatialDir = null, ?string $connection = null)
    {
        $this->geospatialDir = $geospatialDir ?? storage_path('app/geospatial');
        $this->connection = $connection;
    }

    public function acquireLock(): ?Lock
    {
        $lock = Cache::lock(self::LOCK_KEY, self::LOCK_TTL_SECONDS);

        return $lock->get() ? $lock : null;
    }

    public function releaseLock(?Lock $lock = null): void
    {
        try {
            if ($lock !== null) {
                $lock->release();
            } else {
                Cache::lock(self::LOCK_KEY, self::LOCK_TTL_SECONDS)->forceRelease();
            }
        } catch (Throwable) {
            // Abaikan jika lock sudah dilepas atau kedaluwarsa
        }
    }

    /**
     * Daftar konfigurasi 4 layer WFS GeoNode Bantul.
     */
    public function getLayerDefinitions(): array
    {
        return [
            'trisk_banjir' => [
                'type_name'           => 'geonode:trisk_banjir',
                'url'                 => $this->ensureSrs4326((string) config('bantul.geoserver_wfs_risk_url')),
                'geometry_types'      => ['MultiPolygon', 'Polygon'],
                'required_properties' => ['ogc_fid', 'desa', 'kecamatan', 'trisk', 'skor_trisk'],
                'snapshot_file'       => $this->geospatialDir.DIRECTORY_SEPARATOR.'risk_flood_zones.geojson',
                'cache_key'           => 'geoserver_wfs_risk_geojson',
            ],
            'permukiman_kalurahan' => [
                'type_name'           => 'stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kalurahan',
                'url'                 => $this->ensureSrs4326((string) config('bantul.geoserver_wfs_settlement_kalurahan_url')),
                'geometry_types'      => ['MultiPolygon', 'Polygon'],
                'required_properties' => ['wilayah'],
                'snapshot_file'       => $this->geospatialDir.DIRECTORY_SEPARATOR.'settlement_kalurahan_2023.geojson',
                'cache_key'           => 'geoserver_wfs_settlement_kalurahan_geojson',
            ],
            'stasiun_hujan' => [
                'type_name'           => 'geonode:poshujan_pt_5k',
                'url'                 => $this->ensureSrs4326((string) config('bantul.geoserver_wfs_stations_url')),
                'geometry_types'      => ['Point'],
                'required_properties' => ['namobj'],
                'snapshot_file'       => $this->geospatialDir.DIRECTORY_SEPARATOR.'rainfall_stations.geojson',
                'cache_key'           => 'geoserver_wfs_rainfall_stations_geojson',
            ],
            'permukiman_kapanewon' => [
                'type_name'           => 'stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kapanewon',
                'url'                 => $this->ensureSrs4326((string) config('bantul.geoserver_wfs_settlement_kapanewon_url')),
                'geometry_types'      => ['MultiPolygon', 'Polygon'],
                'required_properties' => ['wilayah'],
                'snapshot_file'       => $this->geospatialDir.DIRECTORY_SEPARATOR.'settlement_kapanewon_2023.geojson',
                'cache_key'           => 'geoserver_wfs_settlement_kapanewon_geojson',
            ],
        ];
    }

    /**
     * Sinkronkan seluruh atau sebagian layer WFS ke PostgreSQL dan snapshot GeoJSON atomik.
     */
    public function syncLayers(array $options = []): array
    {
        $startTime = microtime(true);
        $timeout = max(1, (int) ($options['timeout'] ?? self::DEFAULT_TIMEOUT_SECONDS));
        $maxAttempts = max(1, (int) ($options['max_attempts'] ?? self::DEFAULT_MAX_ATTEMPTS));
        $totalTimeout = max(0, (int) ($options['total_timeout'] ?? self::DEFAULT_TOTAL_TIMEOUT_SECONDS));
        $deadline = $totalTimeout > 0 ? microtime(true) + $totalTimeout : null;
        $dryRun = (bool) ($options['dry_run'] ?? false);
        $requestedLayer = (string) ($options['layer'] ?? 'all');

        $definitions = $this->getLayerDefinitions();
        if ($requestedLayer !== 'all') {
            if (! isset($definitions[$requestedLayer])) {
                throw new RuntimeException("Layer WFS '{$requestedLayer}' tidak dikenali.");
            }
            $definitions = [$requestedLayer => $definitions[$requestedLayer]];
        }

        $results = [];
        $succeeded = 0;
        $failed = 0;
        $cycleId = $dryRun
            ? null
            : (string) ($options['cycle_id'] ?? 'wfs_'.now()->format('Ymd_His').'_'.substr(bin2hex(random_bytes(3)), 0, 6));

        foreach ($definitions as $layerKey => $config) {
            $layerTimeout = $timeout;

            if ($deadline !== null) {
                $remaining = $deadline - microtime(true);
                if ($remaining <= 1) {
                    $layerResult = [
                        'layer' => $layerKey,
                        'type_name' => $config['type_name'] ?? null,
                        'feature_count' => 0,
                        'inserted' => 0,
                        'updated' => 0,
                        'deleted' => 0,
                        'unchanged' => 0,
                        'duration_sec' => 0.0,
                        'status' => 'FAILED',
                        'error' => 'Batas total WFS tercapai sebelum layer diproses.',
                    ];
                    $results[$layerKey] = $layerResult;
                    $failed++;
                    if (! $dryRun) {
                        $this->recordSyncLog($layerResult, $cycleId);
                    }

                    continue;
                }

                // Bagi sisa waktu ke seluruh percobaan agar batas total ditegakkan.
                $layerTimeout = max(1, min($timeout, (int) floor($remaining / max(1, $maxAttempts))));
            }

            $layerResult = $this->syncSingleLayer($layerKey, $config, $layerTimeout, $maxAttempts, $dryRun);
            $results[$layerKey] = $layerResult;

            if ($layerResult['status'] === 'SUCCESS') {
                $succeeded++;
            } else {
                $failed++;
            }

            if (! $dryRun) {
                $this->recordSyncLog($layerResult, $cycleId);
            }
        }

        return [
            'status'       => $failed === 0 ? 'SUCCESS' : ($succeeded > 0 ? 'PARTIAL' : 'FAILED'),
            'total_layers' => count($definitions),
            'succeeded'    => $succeeded,
            'failed'       => $failed,
            'duration_sec' => round(microtime(true) - $startTime, 3),
            'layers'       => $results,
        ];
    }

    /**
     * Sinkronkan satu layer WFS secara terisolasi.
     */
    protected function syncSingleLayer(
        string $layerKey,
        array $config,
        int $timeout,
        int $maxAttempts,
        bool $dryRun
    ): array {
        $startTime = microtime(true);

        try {
            $payload = $this->fetchAndValidateGeoJson($config, $timeout, $maxAttempts);
            $features = $payload['features'];

            $summary = match ($layerKey) {
                'trisk_banjir'         => $this->applyRiskLayer($features, $payload, $config, $dryRun),
                'stasiun_hujan'        => $this->applyStationsLayer($features, $payload, $config, $dryRun),
                'permukiman_kalurahan' => $this->applySettlementLayer($features, $payload, $config, 'KALURAHAN', $dryRun),
                'permukiman_kapanewon' => $this->applySettlementLayer($features, $payload, $config, 'KAPANEWON', $dryRun),
                default                => throw new RuntimeException("Handler layer '{$layerKey}' belum tersedia."),
            };

            $duration = round(microtime(true) - $startTime, 3);
            $result = array_merge($summary, [
                'layer'         => $layerKey,
                'type_name'     => $config['type_name'],
                'feature_count' => count($features),
                'duration_sec'  => $duration,
                'status'        => 'SUCCESS',
                'error'         => null,
            ]);

            Log::channel('satu_data_sync')->info("[WfsSyncService] Sinkronisasi layer {$layerKey} berhasil.", $result);

            return $result;
        } catch (Throwable $e) {
            $duration = round(microtime(true) - $startTime, 3);
            $result = [
                'layer'         => $layerKey,
                'type_name'     => $config['type_name'],
                'feature_count' => 0,
                'inserted'      => 0,
                'updated'       => 0,
                'deleted'       => 0,
                'unchanged'     => 0,
                'duration_sec'  => $duration,
                'status'        => 'FAILED',
                'error'         => $e->getMessage(),
            ];

            Log::channel('satu_data_sync')->error("[WfsSyncService] Sinkronisasi layer {$layerKey} gagal: {$e->getMessage()}", $result);

            return $result;
        }
    }

    /**
     * Simpan riwayat sinkronisasi layer ke PostgreSQL.
     * Kegagalan pencatatan tidak boleh menggagalkan proses sinkronisasi data.
     */
    protected function recordSyncLog(array $result, ?string $cycleId): void
    {
        try {
            $connection = $this->resolveConnection();
            if (! Schema::connection($connection)->hasTable('wfs_sync_logs')) {
                return;
            }

            WfsSyncLog::on($connection)->create([
                'cycle_id' => $cycleId,
                'executed_at' => now(),
                'layer' => (string) ($result['layer'] ?? 'unknown'),
                'type_name' => $result['type_name'] ?? null,
                'status' => (string) ($result['status'] ?? 'FAILED'),
                'feature_count' => (int) ($result['feature_count'] ?? 0),
                'inserted_count' => (int) ($result['inserted'] ?? 0),
                'updated_count' => (int) ($result['updated'] ?? 0),
                'deleted_count' => (int) ($result['deleted'] ?? 0),
                'unchanged_count' => (int) ($result['unchanged'] ?? 0),
                'years_detected' => $result['years_detected'] ?? null,
                'duration_sec' => $result['duration_sec'] ?? null,
                'error_message' => isset($result['error']) ? (string) $result['error'] : null,
            ]);
        } catch (Throwable $e) {
            Log::channel('satu_data_sync')->warning('[WfsSyncService] Gagal menyimpan riwayat sinkronisasi WFS: '.$e->getMessage());
        }
    }

    /**
     * Ambil dan validasi GeoJSON FeatureCollection dari endpoint WFS.
     */
    protected function fetchAndValidateGeoJson(array $config, int $timeout, int $maxAttempts): array
    {
        $request = Http::timeout($timeout)
            ->withHeaders([
                'Accept'     => 'application/json',
                'User-Agent' => 'BantulFloodIntelligence/2.0 (Diskominfo Bantul)',
            ]);

        if (! config('bantul.satu_data_verify_ssl', false)) {
            $request = $request->withoutVerifying();
        }

        if ($maxAttempts > 1) {
            $request = $request->retry($maxAttempts, 500, throw: false);
        }

        $response = $request->get($config['url']);
        if (! $response->successful()) {
            throw new RuntimeException("HTTP status {$response->status()} dari WFS {$config['type_name']}.");
        }

        $body = $response->body();
        if (trim($body) === '') {
            throw new RuntimeException("Respons WFS {$config['type_name']} kosong.");
        }

        try {
            $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            throw new RuntimeException("JSON WFS {$config['type_name']} tidak valid: {$e->getMessage()}", 0, $e);
        }

        if (! is_array($data) || ($data['type'] ?? null) !== 'FeatureCollection') {
            throw new RuntimeException("Payload WFS {$config['type_name']} bukan FeatureCollection yang valid.");
        }

        $features = $data['features'] ?? null;
        if (! is_array($features) || empty($features)) {
            throw new RuntimeException("FeatureCollection WFS {$config['type_name']} kosong.");
        }

        $this->validateCrs($data, $config['type_name']);

        foreach ($features as $idx => $feature) {
            if (! is_array($feature)) {
                throw new RuntimeException("Fitur #{$idx} pada {$config['type_name']} tidak valid.");
            }
            $this->validateGeometry(
                $feature['geometry'] ?? null,
                $config['geometry_types'],
                $config['type_name'],
                $idx
            );
            $props = $feature['properties'] ?? null;
            if (! is_array($props)) {
                throw new RuntimeException("Properties fitur #{$idx} pada {$config['type_name']} hilang.");
            }
            foreach ($config['required_properties'] as $reqProp) {
                $val = $props[$reqProp] ?? null;
                if ($reqProp === 'namobj' && ($val === null || trim((string) $val) === '')) {
                    $val = $props['nama_stasiun'] ?? null;
                }
                if ($val === null || trim((string) $val) === '') {
                    throw new RuntimeException("Atribut wajib '{$reqProp}' kosong pada fitur #{$idx} ({$config['type_name']}).");
                }
            }
        }

        return $data;
    }

    protected function applyRiskLayer(array $features, array $payload, array $config, bool $dryRun): array
    {
        $conn = $this->resolveConnection();
        $kalurahanMap = $this->loadKalurahanMap($conn);
        $now = now()->toDateTimeString();

        $incomingByKey = [];
        foreach ($features as $feature) {
            $props = $feature['properties'];
            $ogcFid = (int) $props['ogc_fid'];
            if (isset($incomingByKey[$ogcFid])) {
                throw new RuntimeException("Duplikasi identifier ogc_fid '{$ogcFid}' pada layer {$config['type_name']}.");
            }
            $rawDesa = trim((string) ($props['desa'] ?? ''));
            $stdDesa = self::TOPONYM_MAP[strtolower($rawDesa)] ?? $rawDesa;
            $kodeKal = $kalurahanMap[strtolower($stdDesa)] ?? null;
            $skorTrisk = (int) ($props['skor_trisk'] ?? 1);
            $kategori = match ($skorTrisk) {
                1 => 'Rendah',
                2 => 'Sedang',
                3 => 'Tinggi',
                default => 'Sedang',
            };

            $rawProps = [
                'luas'      => $props['luas'] ?? null,
                'kelas'     => $props['kelas'] ?? null,
                'desa_asli' => $rawDesa,
                'tkap'      => $props['tkap'] ?? null,
                'skor_tkap' => $props['skor_tkap'] ?? null,
            ];

            $wkt = $this->geoJsonToWkt($feature['geometry']);
            $record = [
                'ogc_fid'         => $ogcFid,
                'kode_kalurahan'  => $kodeKal,
                'nama_desa'       => $stdDesa,
                'nama_kecamatan'  => trim((string) ($props['kecamatan'] ?? '')),
                'trisk'           => (int) ($props['trisk'] ?? 0),
                'skor_trisk'      => $skorTrisk,
                'kategori_risiko' => $kategori,
                'ta_ban'          => isset($props['ta_ban']) ? (int) $props['ta_ban'] : null,
                'skorta_ban'      => isset($props['skorta_ban']) ? (int) $props['skorta_ban'] : null,
                'ipt'             => isset($props['ipt']) ? round((float) $props['ipt'], 3) : null,
                'skor_ipt'        => isset($props['skor_ipt']) ? (int) $props['skor_ipt'] : null,
                'iker_ban'        => isset($props['iker_ban']) ? (int) $props['iker_ban'] : null,
                'skoriker'        => isset($props['skoriker']) ? (int) $props['skoriker'] : null,
                'geom'            => $wkt,
                'raw_properties'  => json_encode($rawProps, JSON_UNESCAPED_SLASHES),
                'created_at'      => $now,
                'updated_at'      => $now,
            ];

            $incomingByKey[$ogcFid] = [
                'record' => $record,
                'hash'   => $this->computeHash([
                    $record['kode_kalurahan'],
                    $record['nama_desa'],
                    $record['nama_kecamatan'],
                    $record['trisk'],
                    $record['skor_trisk'],
                    $record['ta_ban'],
                    $record['skorta_ban'],
                    $record['ipt'],
                    $record['skor_ipt'],
                    $record['iker_ban'],
                    $record['skoriker'],
                    $this->normalizeGeometryForHash($feature['geometry']),
                ]),
            ];
        }

        $existingRows = $this->withGeomEwkt(FactRisikoBanjir::on($conn)->newQuery())->get()->keyBy('ogc_fid');
        $existingHashes = [];
        foreach ($existingRows as $fid => $row) {
            $existingHashes[(int) $fid] = $this->computeHash([
                $row->kode_kalurahan,
                $row->nama_desa,
                $row->nama_kecamatan,
                (int) $row->trisk,
                (int) $row->skor_trisk,
                $row->ta_ban !== null ? (int) $row->ta_ban : null,
                $row->skorta_ban !== null ? (int) $row->skorta_ban : null,
                $row->ipt !== null ? round((float) $row->ipt, 3) : null,
                $row->skor_ipt !== null ? (int) $row->skor_ipt : null,
                $row->iker_ban !== null ? (int) $row->iker_ban : null,
                $row->skoriker !== null ? (int) $row->skoriker : null,
                $this->normalizeGeometryForHash($this->ewktToGeometry($row)),
            ]);
        }

        $diff = $this->diffKeyedRecords($incomingByKey, $existingHashes);

        if (! $dryRun) {
            $this->persistTransactionAndSnapshot($conn, $payload, $config['snapshot_file'], function () use ($conn, $diff) {
                if (! empty($diff['upsert'])) {
                    foreach (array_chunk($diff['upsert'], 100) as $chunk) {
                        FactRisikoBanjir::on($conn)->upsert(
                            $chunk,
                            ['ogc_fid'],
                            [
                                'kode_kalurahan', 'nama_desa', 'nama_kecamatan',
                                'trisk', 'skor_trisk', 'kategori_risiko',
                                'ta_ban', 'skorta_ban', 'ipt', 'skor_ipt',
                                'iker_ban', 'skoriker', 'geom', 'raw_properties', 'updated_at',
                            ]
                        );
                    }
                }
                if (! empty($diff['delete_keys'])) {
                    FactRisikoBanjir::on($conn)->whereIn('ogc_fid', $diff['delete_keys'])->delete();
                }
            });

            Cache::forget($config['cache_key']);
        }

        return $diff['counts'];
    }

    protected function applyStationsLayer(array $features, array $payload, array $config, bool $dryRun): array
    {
        $conn = $this->resolveConnection();
        $now = now()->toDateTimeString();

        $incomingByKey = [];
        $seenStations = [];
        foreach ($features as $feature) {
            $props = $feature['properties'];
            $nama = trim((string) ($props['namobj'] ?? $props['nama_stasiun'] ?? ''));
            $normKey = strtolower($nama);
            if (isset($seenStations[$normKey])) {
                throw new RuntimeException("Duplikasi identifier stasiun '{$nama}' pada layer {$config['type_name']}.");
            }
            $seenStations[$normKey] = true;
            $lon = round((float) $feature['geometry']['coordinates'][0], 7);
            $lat = round((float) $feature['geometry']['coordinates'][1], 7);
            $wkt = $this->geoJsonToWkt($feature['geometry']);

            $record = [
                'nama_stasiun'             => $nama,
                'nama_stasiun_normalisasi' => strtolower($nama),
                'objectid'                 => isset($props['objectid']) ? (int) $props['objectid'] : null,
                'fcode'                    => $props['fcode'] ?? null,
                'latitude'                 => $lat,
                'longitude'                => $lon,
                'geom'                     => $wkt,
                'raw_properties'           => json_encode($props, JSON_UNESCAPED_SLASHES),
                'created_at'               => $now,
                'updated_at'               => $now,
            ];

            $incomingByKey[$nama] = [
                'record' => $record,
                'hash'   => $this->computeHash([
                    $record['nama_stasiun_normalisasi'],
                    $record['objectid'],
                    $record['fcode'],
                    $record['latitude'],
                    $record['longitude'],
                    $this->normalizeGeometryForHash($feature['geometry']),
                ]),
            ];
        }

        $existingRows = $this->withGeomEwkt(DimStasiun::on($conn)->newQuery())->get()->keyBy('nama_stasiun');
        $existingHashes = [];
        foreach ($existingRows as $nama => $row) {
            $existingHashes[(string) $nama] = $this->computeHash([
                $row->nama_stasiun_normalisasi,
                $row->objectid !== null ? (int) $row->objectid : null,
                $row->fcode,
                round((float) $row->latitude, 7),
                round((float) $row->longitude, 7),
                $this->normalizeGeometryForHash($this->ewktToGeometry($row)),
            ]);
        }

        $diff = $this->diffKeyedRecords($incomingByKey, $existingHashes);

        if (! $dryRun) {
            $this->persistTransactionAndSnapshot($conn, $payload, $config['snapshot_file'], function () use ($conn, $diff, $existingRows) {
                if (! empty($diff['upsert'])) {
                    DimStasiun::on($conn)->upsert(
                        $diff['upsert'],
                        ['nama_stasiun'],
                        ['nama_stasiun_normalisasi', 'objectid', 'fcode', 'latitude', 'longitude', 'geom', 'raw_properties', 'updated_at']
                    );
                }
                if (! empty($diff['delete_keys'])) {
                    $stationIds = $existingRows->only($diff['delete_keys'])->pluck('station_id')->all();
                    if (! empty($stationIds)) {
                        FactCurahHujan::on($conn)->whereIn('station_id', $stationIds)->update(['station_id' => null]);
                    }
                    DimStasiun::on($conn)->whereIn('nama_stasiun', $diff['delete_keys'])->delete();
                }
            });

            Cache::forget($config['cache_key']);
        }

        return $diff['counts'];
    }

    protected function applySettlementLayer(
        array $features,
        array $payload,
        array $config,
        string $level,
        bool $dryRun
    ): array {
        $conn = $this->resolveConnection();
        $now = now()->toDateTimeString();
        $dimMap = $this->loadSettlementDimensionMap($conn, $level);

        $years = $this->extractDynamicYears($features);
        if (empty($years)) {
            throw new RuntimeException("Tidak ada kolom tahun_YYYY pada layer {$config['type_name']}.");
        }

        $incomingByKey = [];
        $seenWilayah = [];
        foreach ($features as $feature) {
            $props = $feature['properties'];
            $rawNama = trim((string) ($props['wilayah'] ?? $props['namobj'] ?? ''));
            $stdNama = self::TOPONYM_MAP[strtolower($rawNama)] ?? $rawNama;
            $normKey = strtolower($stdNama);

            $dim = $dimMap[$normKey] ?? null;
            if ($dim === null) {
                throw new RuntimeException("Identitas wilayah '{$rawNama}' tidak ditemukan pada dimensi {$level} ({$config['type_name']}).");
            }

            $nama = $dim['nama'];
            $kode = $dim['kode'];
            if (isset($seenWilayah[strtolower($nama)])) {
                throw new RuntimeException("Duplikasi identifier wilayah '{$nama}' pada layer {$config['type_name']}.");
            }
            $seenWilayah[strtolower($nama)] = true;

            foreach ($years as $year) {
                $col = "tahun_{$year}";
                $raw = $props[$col] ?? null;
                $val = ($raw !== null && $raw !== '' && is_numeric($raw)) ? round((float) $raw, 4) : null;

                $key = "{$nama}|{$level}|{$year}";
                $record = [
                    'kode_wilayah'             => $kode,
                    'nama_wilayah'             => $nama,
                    'level_wilayah'            => $level,
                    'tahun'                    => $year,
                    'luas_permukiman_rawan_ha' => $val,
                    'created_at'               => $now,
                    'updated_at'               => $now,
                ];

                $incomingByKey[$key] = [
                    'record' => $record,
                    'hash'   => $this->computeHash([
                        $record['kode_wilayah'],
                        $val !== null ? number_format($val, 4, '.', '') : null,
                    ]),
                ];
            }
        }

        $existingRows = FactPermukimanRawan::on($conn)
            ->where('level_wilayah', $level)
            ->get();

        $existingHashes = [];
        $existingKeyMeta = [];
        foreach ($existingRows as $row) {
            $key = "{$row->nama_wilayah}|{$row->level_wilayah}|{$row->tahun}";
            $val = $row->luas_permukiman_rawan_ha !== null
                ? number_format((float) $row->luas_permukiman_rawan_ha, 4, '.', '')
                : null;
            $existingHashes[$key] = $this->computeHash([
                $row->kode_wilayah,
                $val,
            ]);
            $existingKeyMeta[$key] = [
                'nama_wilayah'  => $row->nama_wilayah,
                'level_wilayah' => $row->level_wilayah,
                'tahun'         => (int) $row->tahun,
            ];
        }

        $diff = $this->diffKeyedRecords($incomingByKey, $existingHashes);

        if (! $dryRun) {
            $this->persistTransactionAndSnapshot($conn, $payload, $config['snapshot_file'], function () use ($conn, $diff, $existingKeyMeta) {
                if (! empty($diff['upsert'])) {
                    foreach (array_chunk($diff['upsert'], 100) as $chunk) {
                        FactPermukimanRawan::on($conn)->upsert(
                            $chunk,
                            ['nama_wilayah', 'level_wilayah', 'tahun'],
                            ['kode_wilayah', 'luas_permukiman_rawan_ha', 'updated_at']
                        );
                    }
                }
                if (! empty($diff['delete_keys'])) {
                    foreach ($diff['delete_keys'] as $delKey) {
                        $meta = $existingKeyMeta[$delKey] ?? null;
                        if ($meta !== null) {
                            FactPermukimanRawan::on($conn)
                                ->where('nama_wilayah', $meta['nama_wilayah'])
                                ->where('level_wilayah', $meta['level_wilayah'])
                                ->where('tahun', $meta['tahun'])
                                ->delete();
                        }
                    }
                }
            });

            Cache::forget($config['cache_key']);
        }

        $counts = $diff['counts'];
        $counts['years_detected'] = $years;

        return $counts;
    }

    /**
     * Ekstrak seluruh tahun dari pola kolom tahun_YYYY secara dinamis.
     *
     * @return int[]
     */
    protected function extractDynamicYears(array $features): array
    {
        $years = [];
        foreach ($features as $feature) {
            foreach (array_keys($feature['properties'] ?? []) as $key) {
                if (preg_match('/^tahun_(\d{4})$/', (string) $key, $matches)) {
                    $years[(int) $matches[1]] = (int) $matches[1];
                }
            }
        }
        ksort($years);

        return array_values($years);
    }

    /**
     * Jalankan transaksi DB dan penulisan snapshot GeoJSON atomik dengan backup-swap.
     * Jika penulisan atau penggantian snapshot gagal, snapshot lama dipulihkan dan transaksi DB di-rollback.
     */
    protected function persistTransactionAndSnapshot(
        string $conn,
        array $payload,
        string $snapshotPath,
        callable $dbMutation
    ): void {
        $dir = dirname($snapshotPath);
        if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new RuntimeException("Gagal membuat direktori snapshot: {$dir}");
        }

        $tempPath = $snapshotPath.'.tmp.'.uniqid();
        $encoded = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($encoded === false) {
            throw new RuntimeException('Gagal meng-encode payload GeoJSON untuk snapshot.');
        }

        $backupPath = null;

        try {
            DB::connection($conn)->transaction(function () use ($dbMutation, $tempPath, $snapshotPath, $encoded, &$backupPath) {
                $dbMutation();

                $written = @file_put_contents($tempPath, $encoded, LOCK_EX);
                if ($written === false || $written !== strlen($encoded)) {
                    throw new RuntimeException("Gagal menulis penuh file snapshot sementara: {$tempPath}");
                }

                if (is_file($snapshotPath)) {
                    $backupPath = $snapshotPath.'.bak.'.uniqid();
                    if (! $this->moveFile($snapshotPath, $backupPath)) {
                        $backupPath = null;
                        throw new RuntimeException("Gagal membuat backup snapshot lama sebelum penggantian: {$snapshotPath}");
                    }
                }

                if (! $this->moveFile($tempPath, $snapshotPath)) {
                    throw new RuntimeException("Gagal memindahkan snapshot baru ke: {$snapshotPath}");
                }
            });

            if ($backupPath !== null && is_file($backupPath)) {
                @unlink($backupPath);
            }
        } catch (Throwable $e) {
            if ($backupPath !== null && is_file($backupPath) && ! is_file($snapshotPath)) {
                $this->moveFile($backupPath, $snapshotPath);
            }
            throw $e;
        } finally {
            if (is_file($tempPath)) {
                @unlink($tempPath);
            }
        }
    }

    protected function moveFile(string $from, string $to): bool
    {
        return @rename($from, $to);
    }

    protected function diffKeyedRecords(array $incomingByKey, array $existingHashes): array
    {
        $upsert = [];
        $inserted = 0;
        $updated = 0;
        $unchanged = 0;

        foreach ($incomingByKey as $key => $entry) {
            if (! array_key_exists($key, $existingHashes)) {
                $inserted++;
                $upsert[] = $entry['record'];
            } elseif ($existingHashes[$key] !== $entry['hash']) {
                $updated++;
                $upsert[] = $entry['record'];
            } else {
                $unchanged++;
            }
        }

        $deleteKeys = array_values(array_diff(array_keys($existingHashes), array_keys($incomingByKey)));

        return [
            'upsert'      => $upsert,
            'delete_keys' => $deleteKeys,
            'counts'      => [
                'inserted'  => $inserted,
                'updated'   => $updated,
                'deleted'   => count($deleteKeys),
                'unchanged' => $unchanged,
            ],
        ];
    }

    public function normalizeGeometryForHash(?array $geom): ?array
    {
        if ($geom === null || ! isset($geom['type'], $geom['coordinates']) || ! is_array($geom['coordinates'])) {
            return null;
        }

        $type = (string) $geom['type'];
        $coords = $geom['coordinates'];

        if ($type === 'Polygon') {
            $type = 'MultiPolygon';
            $coords = [$coords];
        }

        return [
            'type'        => $type,
            'coordinates' => $this->normalizeCoordinatesRecursive($coords),
        ];
    }

    protected function normalizeCoordinatesRecursive(array $items): array
    {
        $normalized = [];
        foreach ($items as $item) {
            if (is_array($item)) {
                $normalized[] = $this->normalizeCoordinatesRecursive($item);
            } elseif (is_numeric($item)) {
                $normalized[] = number_format(round((float) $item, 7), 7, '.', '');
            }
        }

        return $normalized;
    }

    protected function computeHash(array $parts): string
    {
        return hash('sha256', json_encode($parts, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    protected function resolveConnection(): string
    {
        return $this->connection ?: config('database.default');
    }

    protected function loadSettlementDimensionMap(string $conn, string $level): array
    {
        $map = [];
        if ($level === 'KALURAHAN') {
            foreach (DimKalurahan::on($conn)->get(['kode_kalurahan', 'nama_kalurahan']) as $row) {
                $nama = trim((string) $row->nama_kalurahan);
                $map[strtolower($nama)] = ['kode' => (string) $row->kode_kalurahan, 'nama' => $nama];
            }

            return $map;
        }

        foreach (self::KAPANEWON_MAP as $name => $code) {
            $map[strtolower($name)] = ['kode' => $code, 'nama' => $name];
        }
        foreach (DimKapanewon::on($conn)->get(['kode_kapanewon', 'nama_kapanewon']) as $row) {
            $nama = trim((string) $row->nama_kapanewon);
            $map[strtolower($nama)] = ['kode' => (string) $row->kode_kapanewon, 'nama' => $nama];
        }

        return $map;
    }

    protected function loadKalurahanMap(string $conn): array
    {
        $map = [];
        foreach (DimKalurahan::on($conn)->get(['kode_kalurahan', 'nama_kalurahan']) as $row) {
            $map[strtolower(trim((string) $row->nama_kalurahan))] = (string) $row->kode_kalurahan;
        }

        return $map;
    }

    protected function loadKapanewonMap(string $conn): array
    {
        $map = [];
        foreach (self::KAPANEWON_MAP as $name => $code) {
            $map[strtolower($name)] = $code;
        }
        foreach (DimKapanewon::on($conn)->get(['kode_kapanewon', 'nama_kapanewon']) as $row) {
            $map[strtolower(trim((string) $row->nama_kapanewon))] = (string) $row->kode_kapanewon;
        }

        return $map;
    }

    protected function ensureSrs4326(string $url): string
    {
        if (! str_contains($url, 'srsName=')) {
            $url .= (str_contains($url, '?') ? '&' : '?').'srsName=EPSG:4326';
        }

        return $url;
    }

    protected function validateCrs(array $data, string $typeName): void
    {
        if (! isset($data['crs'])) {
            return;
        }
        $crsName = (string) ($data['crs']['properties']['name'] ?? '');
        if ($crsName !== '' && ! str_contains($crsName, '4326') && ! str_contains(strtoupper($crsName), 'CRS84')) {
            throw new RuntimeException("CRS tidak sesuai pada {$typeName}: {$crsName} (wajib EPSG:4326).");
        }
    }

    protected function validateGeometry(mixed $geom, array $expectedTypes, string $typeName, int $idx): void
    {
        if (! is_array($geom)) {
            throw new RuntimeException("Geometri kosong pada fitur #{$idx} ({$typeName}).");
        }

        $type = (string) ($geom['type'] ?? '');
        $coords = $geom['coordinates'] ?? null;

        if (! in_array($type, $expectedTypes, true)) {
            throw new RuntimeException("Tipe geometri '{$type}' tidak sesuai pada fitur #{$idx} ({$typeName}).");
        }

        if (! is_array($coords) || empty($coords)) {
            throw new RuntimeException("Koordinat geometri kosong pada fitur #{$idx} ({$typeName}).");
        }

        if ($type === 'Point') {
            if (count($coords) < 2 || ! is_numeric($coords[0]) || ! is_numeric($coords[1])) {
                throw new RuntimeException("Koordinat Point tidak valid pada fitur #{$idx} ({$typeName}).");
            }
            if ($coords[0] < 110.0 || $coords[0] > 111.0 || $coords[1] < -8.5 || $coords[1] > -7.5) {
                throw new RuntimeException("Koordinat Point di luar wilayah Bantul pada fitur #{$idx} ({$typeName}).");
            }

            return;
        }

        $polygons = $type === 'Polygon' ? [$coords] : $coords;
        foreach ($polygons as $rings) {
            if (! is_array($rings) || empty($rings)) {
                throw new RuntimeException("Ring poligon kosong pada fitur #{$idx} ({$typeName}).");
            }
            foreach ($rings as $ring) {
                if (! is_array($ring) || count($ring) < 4) {
                    throw new RuntimeException("Linear ring < 4 titik pada fitur #{$idx} ({$typeName}).");
                }
                $first = reset($ring);
                $last = end($ring);
                if (! is_array($first) || ! is_array($last) || abs($first[0] - $last[0]) > 0.000001 || abs($first[1] - $last[1]) > 0.000001) {
                    throw new RuntimeException("Linear ring tidak tertutup pada fitur #{$idx} ({$typeName}).");
                }
            }
        }
    }

    protected function geoJsonToWkt(array $geom): string
    {
        $type = $geom['type'];
        $coords = $geom['coordinates'];

        if ($type === 'Point') {
            return sprintf('SRID=4326;POINT(%s %s)', $coords[0], $coords[1]);
        }

        $polygons = $type === 'Polygon' ? [$coords] : $coords;
        $polyWkts = [];
        foreach ($polygons as $rings) {
            $ringWkts = [];
            foreach ($rings as $ring) {
                $pts = array_map(fn ($p) => "{$p[0]} {$p[1]}", $ring);
                $ringWkts[] = '('.implode(', ', $pts).')';
            }
            $polyWkts[] = '('.implode(', ', $ringWkts).')';
        }

        return 'SRID=4326;MULTIPOLYGON('.implode(', ', $polyWkts).')';
    }
}
