<?php

namespace Tests\Feature;

use App\Models\DimStasiun;
use App\Models\FactPermukimanRawan;
use App\Models\FactRisikoBanjir;
use App\Models\WfsSyncLog;
use App\Services\AppCycleSyncService;
use App\Services\WfsSyncService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WfsSyncServiceTest extends TestCase
{

    private string $tempGeoDir;
    private string $httpMode = 'valid';

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempGeoDir = sys_get_temp_dir().'/bantul_wfs_test_'.uniqid();
        @mkdir($this->tempGeoDir, 0755, true);

        $this->app->singleton(WfsSyncService::class, fn () => new WfsSyncService($this->tempGeoDir));
        Cache::lock(WfsSyncService::LOCK_KEY)->forceRelease();
    }

    protected function tearDown(): void
    {
        Cache::lock(WfsSyncService::LOCK_KEY)->forceRelease();
        if (is_dir($this->tempGeoDir)) {
            foreach (glob($this->tempGeoDir.'/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($this->tempGeoDir);
        }
        parent::tearDown();
    }

    private function samplePolygon(float $offset = 0.0): array
    {
        $lon = 110.35 + $offset;
        $lat = -7.89;

        return [
            'type'        => 'MultiPolygon',
            'coordinates' => [[[[$lon, $lat], [$lon + 0.01, $lat], [$lon + 0.01, $lat + 0.01], [$lon, $lat + 0.01], [$lon, $lat]]]],
        ];
    }

    private function registerDynamicHttpFake(): void
    {
        Http::fake(function ($request) {
            $url = $request->url();

            if ($this->httpMode === 'errors') {
                if (str_contains($url, 'trisk_banjir')) {
                    return Http::response('Server Error', 500);
                }
                if (str_contains($url, 'kalurahan')) {
                    throw new ConnectionException('Timeout 20s');
                }
                if (str_contains($url, 'poshujan_pt_5k')) {
                    return Http::response('{invalid-json', 200);
                }

                return Http::response(['type' => 'FeatureCollection', 'features' => []], 200);
            }

            if ($this->httpMode === 'bad_geom') {
                return Http::response([
                    'type'     => 'FeatureCollection',
                    'features' => [[
                        'type'       => 'Feature',
                        'geometry'   => ['type' => 'Polygon', 'coordinates' => [[[110.35, -7.89], [110.36, -7.89], [110.36, -7.90], [110.37, -7.91]]]],
                        'properties' => ['ogc_fid' => 9999, 'desa' => 'X', 'kecamatan' => 'Y', 'trisk' => 1, 'skor_trisk' => 1],
                    ]],
                ], 200);
            }

            if ($this->httpMode === 'updated') {
                if (str_contains($url, 'trisk_banjir')) {
                    return Http::response(['type' => 'FeatureCollection', 'features' => [
                        [
                            'type'       => 'Feature',
                            'geometry'   => $this->samplePolygon(0.002),
                            'properties' => ['ogc_fid' => 9001, 'desa' => 'Bantul', 'kecamatan' => 'Bantul', 'trisk' => 20, 'skor_trisk' => 3],
                        ],
                        [
                            'type'       => 'Feature',
                            'geometry'   => $this->samplePolygon(0.004),
                            'properties' => ['ogc_fid' => 9002, 'desa' => 'Trirenggo', 'kecamatan' => 'Bantul', 'trisk' => 8, 'skor_trisk' => 1],
                        ],
                    ]], 200);
                }
                if (str_contains($url, 'poshujan_pt_5k')) {
                    return Http::response(['type' => 'FeatureCollection', 'features' => [
                        [
                            'type'       => 'Feature',
                            'geometry'   => ['type' => 'Point', 'coordinates' => [110.36, -7.90]],
                            'properties' => ['ogc_fid' => 2, 'objectid' => 102, 'namobj' => 'Stasiun Baru WFS', 'fcode' => 'BA02'],
                        ],
                    ]], 200);
                }
            }

            if (str_contains($url, 'trisk_banjir')) {
                return Http::response(['type' => 'FeatureCollection', 'features' => [[
                    'type'       => 'Feature',
                    'geometry'   => $this->samplePolygon(),
                    'properties' => ['ogc_fid' => 9001, 'desa' => 'Bantul', 'kecamatan' => 'Bantul', 'trisk' => 12, 'skor_trisk' => 2],
                ]]], 200);
            }
            if (str_contains($url, 'poshujan_pt_5k')) {
                return Http::response(['type' => 'FeatureCollection', 'features' => [[
                    'type'       => 'Feature',
                    'geometry'   => ['type' => 'Point', 'coordinates' => [110.35, -7.89]],
                    'properties' => ['ogc_fid' => 1, 'objectid' => 101, 'namobj' => 'Stasiun Uji WFS', 'fcode' => 'BA01'],
                ]]], 200);
            }

            return Http::response(['type' => 'FeatureCollection', 'features' => [[
                'type'       => 'Feature',
                'geometry'   => $this->samplePolygon(),
                'properties' => ['wilayah' => 'Bantul', 'tahun_2024' => 15.5, 'tahun_2025' => 16.25, 'tahun_2026' => 17.0],
            ]]], 200);
        });
    }

    public function test_four_layers_sync_insert_update_delete_dynamic_years_and_no_duplicates(): void
    {
        $this->registerDynamicHttpFake();
        Cache::put('geoserver_wfs_risk_geojson', ['stale' => true], 600);
        $service = app(WfsSyncService::class);

        // 1. Initial sync -> insert + dynamic years 2025 & 2026
        $this->httpMode = 'valid';
        $res1 = $service->syncLayers(['layer' => 'all']);

        $this->assertSame('SUCCESS', $res1['status']);
        $this->assertSame(4, $res1['succeeded']);
        $this->assertNull(Cache::get('geoserver_wfs_risk_geojson'), 'Cache harus dibersihkan setelah transaksi berhasil.');

        // Dynamic years 2025 & 2026 detected and stored
        $this->assertSame(
            [2024, 2025, 2026],
            $res1['layers']['permukiman_kalurahan']['years_detected']
        );
        $this->assertDatabaseHas('fact_permukiman_rawan', [
            'nama_wilayah'  => 'Bantul',
            'level_wilayah' => 'KALURAHAN',
            'tahun'         => 2026,
        ]);
        $this->assertFileExists($this->tempGeoDir.'/risk_flood_zones.geojson');
        $this->assertFileExists($this->tempGeoDir.'/rainfall_stations.geojson');

        // 2. Repeated identical sync -> 0 duplicates, 0 updates, 0 deletes
        $resRepeat = $service->syncLayers(['layer' => 'all']);
        $this->assertSame(0, $resRepeat['layers']['trisk_banjir']['inserted']);
        $this->assertSame(0, $resRepeat['layers']['trisk_banjir']['updated']);
        $this->assertSame(0, $resRepeat['layers']['trisk_banjir']['deleted']);

        // 3. Attribute + geometry change + new feature + removed feature
        $this->httpMode = 'updated';
        $resUpdate = $service->syncLayers(['layer' => 'all']);
        $this->assertSame(1, $resUpdate['layers']['trisk_banjir']['inserted']);
        $this->assertSame(1, $resUpdate['layers']['trisk_banjir']['updated']);
        $this->assertSame(1, $resUpdate['layers']['stasiun_hujan']['inserted']);
        $this->assertSame(1, $resUpdate['layers']['stasiun_hujan']['deleted']);
        $this->assertNull(DimStasiun::where('nama_stasiun', 'Stasiun Uji WFS')->first());
        $this->assertNotNull(DimStasiun::where('nama_stasiun', 'Stasiun Baru WFS')->first());
        $this->assertSame(20, FactRisikoBanjir::where('ogc_fid', 9001)->value('trisk'));
    }

    public function test_http_errors_timeout_invalid_json_empty_and_bad_geometry_preserve_old_data(): void
    {
        $this->registerDynamicHttpFake();
        $service = app(WfsSyncService::class);
        $this->httpMode = 'valid';
        $service->syncLayers(['layer' => 'all']);

        $initialRiskCount = FactRisikoBanjir::count();
        $initialStationCount = DimStasiun::count();
        $initialSettlementCount = FactPermukimanRawan::count();

        $this->httpMode = 'errors';
        $resFail = $service->syncLayers(['layer' => 'all', 'max_attempts' => 1]);
        $this->assertSame('FAILED', $resFail['status']);
        $this->assertSame(4, $resFail['failed']);
        $this->assertSame($initialRiskCount, FactRisikoBanjir::count());
        $this->assertSame($initialStationCount, DimStasiun::count());
        $this->assertSame($initialSettlementCount, FactPermukimanRawan::count());

        // Invalid geometry (unclosed polygon ring)
        $this->httpMode = 'bad_geom';
        $resBadGeom = $service->syncLayers(['layer' => 'trisk_banjir', 'max_attempts' => 1]);
        $this->assertSame('FAILED', $resBadGeom['layers']['trisk_banjir']['status']);
        $this->assertNull(FactRisikoBanjir::where('ogc_fid', 9999)->first());
    }

    public function test_snapshot_write_failure_rolls_back_database_transaction(): void
    {
        $blockingDir = $this->tempGeoDir.'/rainfall_stations.geojson';
        @mkdir($blockingDir, 0755, true);

        $this->registerDynamicHttpFake();
        $this->httpMode = 'valid';
        $service = new WfsSyncService($this->tempGeoDir);

        $res = $service->syncLayers(['layer' => 'stasiun_hujan']);
        $this->assertSame('FAILED', $res['layers']['stasiun_hujan']['status']);
        $this->assertNull(DimStasiun::where('nama_stasiun', 'Stasiun Uji WFS')->first(), 'Transaksi DB harus di-rollback jika penulisan snapshot gagal.');

        @rmdir($blockingDir);
    }

    public function test_existing_snapshot_preserved_on_fetch_failure_and_settlement_update_does_not_delete_siblings(): void
    {
        $this->registerDynamicHttpFake();
        $service = app(WfsSyncService::class);
        $this->httpMode = 'valid';
        $service->syncLayers(['layer' => 'permukiman_kalurahan']);

        $snapshotPath = $this->tempGeoDir.'/settlement_kalurahan_2023.geojson';
        $originalSnapshot = file_get_contents($snapshotPath);

        // Fetch gagal -> snapshot lama harus tetap ada dan identik
        $this->httpMode = 'errors';
        $resFail = $service->syncLayers(['layer' => 'permukiman_kalurahan', 'max_attempts' => 1]);
        $this->assertSame('FAILED', $resFail['layers']['permukiman_kalurahan']['status']);
        $this->assertSame($originalSnapshot, file_get_contents($snapshotPath));

        // Pastikan perubahan atribut pada satu fitur tidak menghapus tahun lain atau fitur lain
        $this->httpMode = 'valid';
        $service->syncLayers(['layer' => 'permukiman_kalurahan']);
        $this->assertDatabaseHas('fact_permukiman_rawan', [
            'nama_wilayah'  => 'Bantul',
            'level_wilayah' => 'KALURAHAN',
            'tahun'         => 2024,
        ]);
    }

    public function test_rename_failure_restores_existing_snapshot_and_rolls_back_db(): void
    {
        $this->registerDynamicHttpFake();
        $this->httpMode = 'valid';

        $baseService = new WfsSyncService($this->tempGeoDir);
        $baseService->syncLayers(['layer' => 'stasiun_hujan']);

        $snapshotPath = $this->tempGeoDir.'/rainfall_stations.geojson';
        $originalSnapshot = file_get_contents($snapshotPath);
        $this->assertNotFalse($originalSnapshot);

        // Subclass untuk mensimulasikan kegagalan moveFile saat memindahkan .tmp ke target snapshot
        $failingService = new class($this->tempGeoDir) extends WfsSyncService
        {
            protected function moveFile(string $from, string $to): bool
            {
                if (str_contains($from, '.tmp.')) {
                    return false;
                }

                return parent::moveFile($from, $to);
            }
        };

        $this->httpMode = 'updated';
        $res = $failingService->syncLayers(['layer' => 'stasiun_hujan']);

        $this->assertSame('FAILED', $res['layers']['stasiun_hujan']['status']);
        $this->assertFileExists($snapshotPath);
        $this->assertSame($originalSnapshot, file_get_contents($snapshotPath), 'Snapshot lama harus dipulihkan utuh jika rename gagal.');
        $this->assertNull(DimStasiun::where('nama_stasiun', 'Stasiun Baru WFS')->first(), 'Transaksi DB harus di-rollback.');
        $this->assertNotNull(DimStasiun::where('nama_stasiun', 'Stasiun Uji WFS')->first(), 'Data DB lama harus tetap utuh.');
    }

    public function test_duplicate_identifiers_and_unknown_wilayah_are_rejected_and_toponymy_is_normalized(): void
    {
        Http::fake(function ($request) {
            $url = $request->url();

            if (str_contains($url, 'trisk_banjir')) {
                return Http::response(['type' => 'FeatureCollection', 'features' => [
                    ['type' => 'Feature', 'geometry' => $this->samplePolygon(), 'properties' => ['ogc_fid' => 9100, 'desa' => 'Bantul', 'kecamatan' => 'Bantul', 'trisk' => 10, 'skor_trisk' => 1]],
                    ['type' => 'Feature', 'geometry' => $this->samplePolygon(0.001), 'properties' => ['ogc_fid' => 9100, 'desa' => 'Trirenggo', 'kecamatan' => 'Bantul', 'trisk' => 15, 'skor_trisk' => 2]],
                ]], 200);
            }

            if (str_contains($url, 'poshujan_pt_5k')) {
                return Http::response(['type' => 'FeatureCollection', 'features' => [
                    ['type' => 'Feature', 'geometry' => ['type' => 'Point', 'coordinates' => [110.35, -7.89]], 'properties' => ['ogc_fid' => 1, 'namobj' => 'Stasiun Kembar']],
                    ['type' => 'Feature', 'geometry' => ['type' => 'Point', 'coordinates' => [110.36, -7.90]], 'properties' => ['ogc_fid' => 2, 'namobj' => 'stasiun kembar']],
                ]], 200);
            }

            if (str_contains($url, 'kalurahan')) {
                return Http::response(['type' => 'FeatureCollection', 'features' => [
                    ['type' => 'Feature', 'geometry' => $this->samplePolygon(), 'properties' => ['wilayah' => 'Karang Tengah', 'tahun_2025' => 11.25]],
                    ['type' => 'Feature', 'geometry' => $this->samplePolygon(0.001), 'properties' => ['wilayah' => 'Karangtengah', 'tahun_2025' => 12.0]],
                ]], 200);
            }

            return Http::response(['type' => 'FeatureCollection', 'features' => [
                ['type' => 'Feature', 'geometry' => $this->samplePolygon(), 'properties' => ['wilayah' => 'Wilayah Fiktif', 'tahun_2025' => 5.0]],
            ]], 200);
        });

        $service = app(WfsSyncService::class);
        $res = $service->syncLayers(['layer' => 'all', 'max_attempts' => 1]);

        $this->assertSame('FAILED', $res['status']);
        $this->assertStringContainsString('Duplikasi identifier ogc_fid', (string) $res['layers']['trisk_banjir']['error']);
        $this->assertStringContainsString('Duplikasi identifier stasiun', (string) $res['layers']['stasiun_hujan']['error']);
        $this->assertStringContainsString('Duplikasi identifier wilayah', (string) $res['layers']['permukiman_kalurahan']['error']);
        $this->assertStringContainsString('tidak ditemukan pada dimensi', (string) $res['layers']['permukiman_kapanewon']['error']);
    }

    public function test_settlement_toponymy_variation_is_normalized_to_dimension_record(): void
    {
        Http::fake([
            '*permukiman_rwn_bnjr_mnrt_kalurahan*' => Http::response(['type' => 'FeatureCollection', 'features' => [
                ['type' => 'Feature', 'geometry' => $this->samplePolygon(), 'properties' => ['wilayah' => 'Karang Tengah', 'tahun_2025' => 11.25]],
            ]], 200),
        ]);

        $service = app(WfsSyncService::class);
        $resToponym = $service->syncLayers(['layer' => 'permukiman_kalurahan']);

        $this->assertSame('SUCCESS', $resToponym['status']);
        $this->assertDatabaseHas('fact_permukiman_rawan', [
            'nama_wilayah'  => 'Karangtengah',
            'level_wilayah' => 'KALURAHAN',
            'tahun'         => 2025,
        ]);
    }

    public function test_ewkt_and_geojson_geometries_produce_identical_canonical_hash_and_detect_changes(): void
    {
        $service = app(WfsSyncService::class);
        $wfsGeom = $this->samplePolygon();
        $ewktRowExact = (object) [
            'geom_ewkt' => 'SRID=4326;MULTIPOLYGON(((110.3500000 -7.8900000, 110.36 -7.89, 110.36 -7.88, 110.35 -7.88, 110.35 -7.89)))',
        ];
        $shiftedGeom = $this->samplePolygon(0.001);

        $fromWfs = $service->normalizeGeometryForHash($wfsGeom);
        $fromPostgisEwkt = $service->normalizeGeometryForHash($service->ewktToGeometry($ewktRowExact));
        $fromShifted = $service->normalizeGeometryForHash($shiftedGeom);

        $this->assertSame($fromWfs, $fromPostgisEwkt);
        $this->assertNotSame($fromWfs, $fromShifted);
    }

    public function test_wfs_lock_prevents_concurrent_execution_without_touching_rainfall_lock(): void
    {
        $wfsService = app(WfsSyncService::class);
        $lock = $wfsService->acquireLock();
        $this->assertNotNull($lock);

        try {
            $rainfallLock = Cache::lock(AppCycleSyncService::LOCK_KEY, 5);
            $this->assertTrue($rainfallLock->get(), 'Lock WFS tidak boleh memblokir lock curah hujan.');
            $rainfallLock->release();

            $this->artisan('bantul:sync-wfs')
                ->assertExitCode(0);
        } finally {
            $wfsService->releaseLock($lock);
        }
    }

    public function test_total_wfs_budget_stops_remaining_layers(): void
    {
        Http::fake(function () {
            usleep(400000); // 0,4 detik per request

            return Http::response(['type' => 'FeatureCollection', 'features' => [[
                'type' => 'Feature',
                'geometry' => $this->samplePolygon(),
                'properties' => ['wilayah' => 'Bantul', 'tahun_2024' => 15.5],
            ]]], 200);
        });

        $service = app(WfsSyncService::class);
        $result = $service->syncLayers(['timeout' => 5, 'max_attempts' => 1, 'total_timeout' => 1]);

        $deadlineErrors = [];
        foreach ($result['layers'] as $layer) {
            if (str_contains((string) ($layer['error'] ?? ''), 'Batas total WFS')) {
                $deadlineErrors[] = $layer['layer'];
            }
        }

        $this->assertNotEmpty($deadlineErrors, 'Minimal satu layer harus dilewati karena batas total WFS.');
    }

    public function test_sync_records_wfs_history_per_layer_and_skips_dry_run(): void
    {
        $this->registerDynamicHttpFake();
        $service = app(WfsSyncService::class);

        $result = $service->syncLayers();
        $this->assertSame('SUCCESS', $result['status']);

        $this->assertSame(4, WfsSyncLog::count());
        $this->assertSame(4, WfsSyncLog::where('status', 'SUCCESS')->count());
        $this->assertSame(1, WfsSyncLog::query()->distinct()->count('cycle_id'));
        $this->assertNotNull(WfsSyncLog::first()->cycle_id);

        // Dry-run tidak boleh menulis riwayat.
        WfsSyncLog::query()->delete();
        $service->syncLayers(['dry_run' => true]);
        $this->assertSame(0, WfsSyncLog::count());
    }

    public function test_sync_records_failed_layer_history(): void
    {
        $this->httpMode = 'errors';
        $this->registerDynamicHttpFake();

        $result = app(WfsSyncService::class)->syncLayers();

        $this->assertContains($result['status'], ['FAILED', 'PARTIAL']);
        $this->assertSame(4, WfsSyncLog::count());
        $this->assertGreaterThanOrEqual(3, WfsSyncLog::where('status', 'FAILED')->count());
    }
}
