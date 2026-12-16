<?php

namespace Tests\Feature;

use App\Models\DimStasiun;
use App\Models\FactCurahHujan;
use App\Models\FactPermukimanRawan;
use App\Models\FactRisikoBanjir;
use App\Services\AppCycleSyncService;
use App\Services\RainfallDataService;
use App\Services\SyncAlertService;
use App\Services\WfsSyncService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class SimultaneousFailureRecoveryE2eTest extends TestCase
{

    private string $tempJsonDir;
    private string $tempGeoDir;
    private string $tempStateFile;
    private ?string $backupSyncStatus = null;
    private string $mode = 'baseline';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        $this->tempJsonDir = sys_get_temp_dir().'/bantul_fail_e2e_json_'.uniqid();
        $this->tempGeoDir = sys_get_temp_dir().'/bantul_fail_e2e_geo_'.uniqid();
        $this->tempStateFile = sys_get_temp_dir().'/bantul_fail_e2e_state_'.uniqid().'.json';
        @mkdir($this->tempJsonDir, 0755, true);
        @mkdir($this->tempGeoDir, 0755, true);

        $syncStatusPath = storage_path('app/rainfall_sync_status.json');
        if (is_file($syncStatusPath)) {
            $this->backupSyncStatus = (string) file_get_contents($syncStatusPath);
        }

        // Gunakan state file & direktori sementara agar tidak menyentuh file produksi
        $cycleService = new AppCycleSyncService($this->tempStateFile, cooldownSeconds: 0);
        $this->app->singleton(AppCycleSyncService::class, fn () => $cycleService);
        $this->app->singleton(RainfallDataService::class, fn () => new RainfallDataService($this->tempJsonDir));
        $this->app->singleton(WfsSyncService::class, fn () => new WfsSyncService($this->tempGeoDir));

        // Hindari pengiriman alert eksternal saat pengujian
        $alertMock = Mockery::mock(SyncAlertService::class);
        $alertMock->shouldReceive('sendFailureAlert')->zeroOrMoreTimes();
        $alertMock->shouldReceive('sendRecoveryAlert')->zeroOrMoreTimes();
        $this->app->instance(SyncAlertService::class, $alertMock);

        Cache::lock(AppCycleSyncService::LOCK_KEY)->forceRelease();
        Cache::lock(WfsSyncService::LOCK_KEY)->forceRelease();
    }

    protected function tearDown(): void
    {
        Cache::lock(AppCycleSyncService::LOCK_KEY)->forceRelease();
        Cache::lock(WfsSyncService::LOCK_KEY)->forceRelease();

        if ($this->backupSyncStatus !== null) {
            file_put_contents(storage_path('app/rainfall_sync_status.json'), $this->backupSyncStatus, LOCK_EX);
        }
        if (is_file($this->tempStateFile)) {
            @unlink($this->tempStateFile);
        }
        foreach ([$this->tempJsonDir, $this->tempGeoDir] as $dir) {
            if (is_dir($dir)) {
                foreach (glob($dir.'/*') ?: [] as $file) {
                    @unlink($file);
                }
                @rmdir($dir);
            }
        }
        Mockery::close();
        parent::tearDown();
    }

    private function registerFakeEndpoints(): void
    {
        Http::fake(function ($request) {
            $url = $request->url();

            // 1. REST API Satu Data Curah Hujan
            if (str_contains($url, 'data.bantulkab.go.id') || str_contains($url, '/api/indikator/')) {
                if ($this->mode === 'partial_failure') {
                    return Http::response('Service Unavailable', 503);
                }

                $path = parse_url($url, PHP_URL_PATH) ?: '';
                $idData = basename($path);
                $fixtureFile = storage_path('app/rainfall_api_json/'.str_replace('.', '_', $idData).'.json');
                $payload = json_decode((string) file_get_contents($fixtureFile), true, 512, JSON_THROW_ON_ERROR);

                if ($this->mode === 'recovered') {
                    foreach ($payload['data']['result'] as $idx => &$item) {
                        $item['value'][] = [
                            'year'   => '2026',
                            'value'  => $idx === 0 ? '2.550,00' : '212,50',
                            'status' => 'sementara',
                        ];
                    }
                    unset($item);
                }

                return Http::response($payload, 200);
            }

            // 2. WFS Risiko Banjir (gagal 503 saat partial_failure)
            if (str_contains($url, 'trisk_banjir')) {
                if ($this->mode === 'partial_failure') {
                    return Http::response('GeoServer WFS Unavailable', 503);
                }

                return Http::response(
                    json_decode((string) file_get_contents(storage_path('app/geospatial/risk_flood_zones.geojson')), true, 512, JSON_THROW_ON_ERROR),
                    200
                );
            }

            // 3. WFS Stasiun Hujan
            if (str_contains($url, 'poshujan_pt_5k')) {
                return Http::response(
                    json_decode((string) file_get_contents(storage_path('app/geospatial/rainfall_stations.geojson')), true, 512, JSON_THROW_ON_ERROR),
                    200
                );
            }

            // 4. WFS Permukiman Kalurahan
            if (str_contains($url, 'kalurahan')) {
                $json = json_decode((string) file_get_contents(storage_path('app/geospatial/settlement_kalurahan_2023.geojson')), true, 512, JSON_THROW_ON_ERROR);
                if ($this->mode === 'partial_failure' || $this->mode === 'recovered') {
                    foreach ($json['features'] as &$f) {
                        $f['properties']['tahun_2025'] = 14.75;
                        if ($this->mode === 'recovered') {
                            $f['properties']['tahun_2026'] = 15.25;
                        }
                    }
                    unset($f);
                }

                return Http::response($json, 200);
            }

            // 5. WFS Permukiman Kapanewon
            $json = json_decode((string) file_get_contents(storage_path('app/geospatial/settlement_kapanewon_2023.geojson')), true, 512, JSON_THROW_ON_ERROR);
            if ($this->mode === 'partial_failure' || $this->mode === 'recovered') {
                foreach ($json['features'] as &$f) {
                    $f['properties']['tahun_2025'] = 65.00;
                    if ($this->mode === 'recovered') {
                        $f['properties']['tahun_2026'] = 67.50;
                    }
                }
                unset($f);
            }

            return Http::response($json, 200);
        });
    }

    public function test_simultaneous_api_and_partial_wfs_failure_preserves_old_data_and_recovers_cleanly(): void
    {
        $this->registerFakeEndpoints();

        // Persiapan: buat snapshot WFS awal yang valid di $tempGeoDir
        $this->mode = 'baseline';
        $this->artisan('bantul:sync-wfs')->assertExitCode(0);

        $riskSnapshotPath = $this->tempGeoDir.'/risk_flood_zones.geojson';
        $this->assertFileExists($riskSnapshotPath);
        $riskSnapshotBefore = file_get_contents($riskSnapshotPath);

        $rainCountBefore = FactCurahHujan::count();
        $riskCountBefore = FactRisikoBanjir::count();
        $stationCountBefore = DimStasiun::count();

        // Pasang sentinel cache untuk memverifikasi invalidasi selektif pasca-transaksi
        Cache::put('geoserver_wfs_risk_geojson', ['sentinel' => 'risk_old'], 600);
        Cache::put('geoserver_wfs_settlement_kalurahan_geojson', ['sentinel' => 'kal_old'], 600);

        // ── FASE 1: Kegagalan Simultan (API Rainfall 503 + WFS trisk_banjir 503, WFS lain 200) ──
        $this->mode = 'partial_failure';

        $this->artisan('bantul:sync-rainfall', ['--delay' => 0, '--no-alert' => true, '--no-interpolate' => true])
            ->assertExitCode(1);
        $this->artisan('bantul:sync-wfs')
            ->assertExitCode(1);

        // 1. Data curah hujan lama & risiko banjir lama tetap utuh
        $this->assertSame($rainCountBefore, FactCurahHujan::count());
        $this->assertSame($riskCountBefore, FactRisikoBanjir::count());
        $this->assertSame($stationCountBefore, DimStasiun::count());

        // 2. Snapshot layer yang gagal tetap utuh & tidak ada file .tmp./.bak. tersisa
        $this->assertSame($riskSnapshotBefore, file_get_contents($riskSnapshotPath));
        $this->assertEmpty(glob($this->tempGeoDir.'/*.tmp.*'));
        $this->assertEmpty(glob($this->tempGeoDir.'/*.bak.*'));

        // 3. Layer yang berhasil tetap terupdate (tahun_2025 masuk)
        $this->assertDatabaseHas('fact_permukiman_rawan', [
            'nama_wilayah'  => 'Bantul',
            'level_wilayah' => 'KALURAHAN',
            'tahun'         => 2025,
        ]);

        // 4. Cache hanya diinvalidasi untuk layer yang berhasil, bukan yang gagal
        $this->assertNotNull(Cache::get('geoserver_wfs_risk_geojson'));
        $this->assertNull(Cache::get('geoserver_wfs_settlement_kalurahan_geojson'));

        // 5. Kedua lock dilepas dan status siklus rainfall = FAILED
        $this->assertSame('FAILED', app(AppCycleSyncService::class)->getCycleState()['status']);
        $rainLock = Cache::lock(AppCycleSyncService::LOCK_KEY, 5);
        $wfsLock = Cache::lock(WfsSyncService::LOCK_KEY, 5);
        $this->assertTrue($rainLock->get());
        $this->assertTrue($wfsLock->get());
        $rainLock->release();
        $wfsLock->release();

        // 6. Dashboard & GeoJSON tetap dapat diakses (HTTP 200) saat sumber eksternal gagal
        $this->getJson('/api/dashboard')->assertStatus(200);
        $this->get('/api/geospatial/layers/risk')->assertStatus(200);
        $this->get('/api/geospatial/layers/settlement')->assertStatus(200);
        $this->get('/api/geospatial/layers/stations')->assertStatus(200);

        // ── FASE 2: Pemulihan (API & WFS kembali normal dengan data 2026) ──
        $this->mode = 'recovered';

        $this->artisan('bantul:sync-rainfall', ['--delay' => 0, '--no-alert' => true, '--no-interpolate' => true])
            ->assertExitCode(0);
        $this->artisan('bantul:sync-wfs')
            ->assertExitCode(0);

        $this->assertSame('SUCCESS', app(AppCycleSyncService::class)->getCycleState()['status']);
        $this->assertSame(286, FactCurahHujan::where('tahun', 2026)->count());
        $this->assertSame($rainCountBefore, FactCurahHujan::whereBetween('tahun', [2021, 2025])->count());
        $this->assertDatabaseHas('fact_permukiman_rawan', [
            'nama_wilayah'  => 'Bantul',
            'level_wilayah' => 'KALURAHAN',
            'tahun'         => 2026,
        ]);

        // Tidak ada orphan FK
        $orphans = (int) DB::selectOne('SELECT COUNT(*) AS cnt FROM fact_curah_hujan f LEFT JOIN dim_stasiun s ON f.station_id = s.station_id WHERE f.station_id IS NOT NULL AND s.station_id IS NULL')->cnt;
        $this->assertSame(0, $orphans);

        // Dry-run ulang menunjukkan 0 perubahan tertunda
        $dry = app(WfsSyncService::class)->syncLayers(['layer' => 'all', 'dry_run' => true]);
        foreach (['trisk_banjir', 'permukiman_kalurahan', 'stasiun_hujan', 'permukiman_kapanewon'] as $layer) {
            $this->assertSame(0, $dry['layers'][$layer]['inserted']);
            $this->assertSame(0, $dry['layers'][$layer]['updated']);
            $this->assertSame(0, $dry['layers'][$layer]['deleted']);
        }

        // Endpoint dashboard mencerminkan data 2026 setelah pemulihan
        Cache::flush();
        $dashRecovered = $this->getJson('/api/dashboard');
        $dashRecovered->assertStatus(200);
        $this->assertSame('2021–2026', $dashRecovered->json('meta.sources.rainfall.data_period'));
        $this->assertStringContainsString('2026', (string) $dashRecovered->json('geospatial.layers.settlement.period'));
    }
}
