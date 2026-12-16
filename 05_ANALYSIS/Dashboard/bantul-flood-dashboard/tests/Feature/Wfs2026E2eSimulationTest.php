<?php

namespace Tests\Feature;

use App\Models\DimStasiun;
use App\Models\FactPermukimanRawan;
use App\Models\FactRisikoBanjir;
use App\Services\AppCycleSyncService;
use App\Services\WfsSyncService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Wfs2026E2eSimulationTest extends TestCase
{

    private string $tempGeoDir;
    private string $tempStateFile;
    private string $mode = 'with_2025_2026';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        $this->tempGeoDir = sys_get_temp_dir().'/bantul_wfs_e2e_2026_'.uniqid();
        $this->tempStateFile = sys_get_temp_dir().'/bantul_wfs_e2e_state_'.uniqid().'.json';
        @mkdir($this->tempGeoDir, 0755, true);

        $cycleService = new AppCycleSyncService($this->tempStateFile);
        $cycleService->markSyncCompleted([
            'status'           => 'SUCCESS',
            'synced_count'     => 22,
            'failed_count'     => 0,
            'total_indicators' => 22,
            'duration_sec'     => 1.0,
        ]);
        $this->app->singleton(AppCycleSyncService::class, fn () => $cycleService);
        $this->app->singleton(WfsSyncService::class, fn () => new WfsSyncService($this->tempGeoDir));
        Cache::lock(WfsSyncService::LOCK_KEY)->forceRelease();
    }

    protected function tearDown(): void
    {
        Cache::lock(WfsSyncService::LOCK_KEY)->forceRelease();
        if (is_file($this->tempStateFile)) {
            @unlink($this->tempStateFile);
        }
        if (is_dir($this->tempGeoDir)) {
            foreach (glob($this->tempGeoDir.'/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($this->tempGeoDir);
        }
        parent::tearDown();
    }

    private function registerWfsFixtures(): void
    {
        Http::fake(function ($request) {
            $url = $request->url();

            if (str_contains($url, 'trisk_banjir')) {
                $json = json_decode((string) file_get_contents(storage_path('app/geospatial/risk_flood_zones.geojson')), true, 512, JSON_THROW_ON_ERROR);

                return Http::response($json, 200);
            }

            if (str_contains($url, 'poshujan_pt_5k')) {
                $json = json_decode((string) file_get_contents(storage_path('app/geospatial/rainfall_stations.geojson')), true, 512, JSON_THROW_ON_ERROR);

                return Http::response($json, 200);
            }

            if (str_contains($url, 'kalurahan')) {
                $json = json_decode((string) file_get_contents(storage_path('app/geospatial/settlement_kalurahan_2023.geojson')), true, 512, JSON_THROW_ON_ERROR);
                foreach ($json['features'] as &$f) {
                    $f['properties']['tahun_2025'] = 10.50;
                    $f['properties']['tahun_2026'] = 11.25;
                    if ($this->mode === 'hist_2024_modified') {
                        $wil = strtolower(trim((string) ($f['properties']['wilayah'] ?? '')));
                        if ($wil === 'argodadi') {
                            $f['properties']['tahun_2024'] = 0;
                        } elseif ($wil === 'bantul') {
                            $f['properties']['tahun_2024'] = 42.50;
                        }
                    }
                }
                unset($f);

                return Http::response($json, 200);
            }

            $json = json_decode((string) file_get_contents(storage_path('app/geospatial/settlement_kapanewon_2023.geojson')), true, 512, JSON_THROW_ON_ERROR);
            foreach ($json['features'] as &$f) {
                $f['properties']['tahun_2025'] = 55.00;
                $f['properties']['tahun_2026'] = 60.00;
            }
            unset($f);

            return Http::response($json, 200);
        });
    }

    public function test_e2e_wfs_2025_2026_sync_historical_revision_zero_preservation_and_dashboard_reflection(): void
    {
        $this->registerWfsFixtures();
        $wfsService = app(WfsSyncService::class);

        // 1. Sinkronkan keempat layer dengan tambahan tahun 2025 & 2026
        $this->mode = 'with_2025_2026';
        $res1 = $wfsService->syncLayers(['layer' => 'all']);

        $this->assertSame('SUCCESS', $res1['status']);
        $this->assertSame(4, $res1['succeeded']);
        $this->assertContains(2025, $res1['layers']['permukiman_kalurahan']['years_detected']);
        $this->assertContains(2026, $res1['layers']['permukiman_kalurahan']['years_detected']);
        $this->assertContains(2026, $res1['layers']['permukiman_kapanewon']['years_detected']);

        $this->assertSame(75 * 11, FactPermukimanRawan::where('level_wilayah', 'KALURAHAN')->count());
        $this->assertSame(17 * 11, FactPermukimanRawan::where('level_wilayah', 'KAPANEWON')->count());
        $this->assertSame(249, FactRisikoBanjir::count());
        $this->assertSame(9, DimStasiun::count());

        // 2. Ubah nilai historis tahun 2024 (termasuk nilai 0 valid) lalu sinkronkan ulang
        $this->mode = 'hist_2024_modified';
        $resHist = $wfsService->syncLayers(['layer' => 'permukiman_kalurahan']);
        $this->assertSame('SUCCESS', $resHist['status']);
        $this->assertSame(0, $resHist['layers']['permukiman_kalurahan']['inserted']);
        $this->assertGreaterThanOrEqual(1, $resHist['layers']['permukiman_kalurahan']['updated']);
        $this->assertSame(0, $resHist['layers']['permukiman_kalurahan']['deleted']);

        // Pastikan tahun_2024 = 0 tersimpan sebagai 0.0000 (bukan dihapus), dan 2026 tetap identik
        $argodadi2024 = FactPermukimanRawan::where('nama_wilayah', 'Argodadi')
            ->where('level_wilayah', 'KALURAHAN')
            ->where('tahun', 2024)
            ->value('luas_permukiman_rawan_ha');
        $this->assertNotNull($argodadi2024);
        $this->assertEquals(0.0, (float) $argodadi2024);

        $bantul2024 = FactPermukimanRawan::where('nama_wilayah', 'Bantul')
            ->where('level_wilayah', 'KALURAHAN')
            ->where('tahun', 2024)
            ->value('luas_permukiman_rawan_ha');
        $this->assertEquals(42.50, (float) $bantul2024);

        $bantul2026 = FactPermukimanRawan::where('nama_wilayah', 'Bantul')
            ->where('level_wilayah', 'KALURAHAN')
            ->where('tahun', 2026)
            ->value('luas_permukiman_rawan_ha');
        $this->assertEquals(11.25, (float) $bantul2026);

        // 3. Dry-run ulang dengan fixture identik harus 0 insert, 0 update, 0 delete pada semua layer
        $dryRes = $wfsService->syncLayers(['layer' => 'all', 'dry_run' => true]);
        foreach (['trisk_banjir', 'permukiman_kalurahan', 'stasiun_hujan', 'permukiman_kapanewon'] as $layer) {
            $this->assertSame(0, $dryRes['layers'][$layer]['inserted'], "Layer {$layer} insert harus 0");
            $this->assertSame(0, $dryRes['layers'][$layer]['updated'], "Layer {$layer} update harus 0");
            $this->assertSame(0, $dryRes['layers'][$layer]['deleted'], "Layer {$layer} delete harus 0");
        }

        // 4. Verifikasi endpoint /api/dashboard & /api/geospatial/layers/settlement
        Cache::flush();
        $dashResp = $this->getJson('/api/dashboard');
        $dashResp->assertStatus(200);
        $this->assertSame('2026', $dashResp->json('sources.kalurahan.0.tahun'));
        $this->assertSame('2026', $dashResp->json('sources.kapanewon.0.tahun'));
        $this->assertStringContainsString('2026', (string) $dashResp->json('geospatial.layers.settlement.period'));
        $this->assertSame(75, $dashResp->json('geospatial.layers.settlement.featureCount'));

        $layerResp = $this->get('/api/geospatial/layers/settlement');
        $layerResp->assertStatus(200);
        $geo = json_decode((string) $layerResp->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertCount(75, $geo['features']);
        $bantulFeat = collect($geo['features'])->first(fn ($f) => ($f['properties']['wilayah'] ?? '') === 'Bantul');
        $this->assertNotNull($bantulFeat);
        $this->assertEquals(11.25, (float) $bantulFeat['properties']['tahun_2026']);
        $this->assertEquals(42.50, (float) $bantulFeat['properties']['tahun_2024']);
    }
}
