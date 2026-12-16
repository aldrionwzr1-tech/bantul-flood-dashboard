<?php

namespace Tests\Feature;

use App\Models\DimKalurahan;
use App\Models\DimStasiun;
use App\Models\FactCurahHujan;
use App\Models\FactCurahHujanInterpolasi;
use App\Models\FactPermukimanRawan;
use App\Models\FactRisikoBanjir;
use App\Services\RainfallDataService;
use App\Services\VulnerableSettlementService;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class DynamicServicesMetadataTest extends TestCase
{

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_rainfall_metadata_and_insights_reflect_new_year_2026_and_config_indicator_count(): void
    {
        FactCurahHujan::create([
            'id_data'        => '1.03.0008.13',
            'nama_indikator' => 'Curah Hujan Tahunan Ringinharjo',
            'jenis_periode'  => 'TAHUNAN',
            'tahun'          => 2026,
            'bulan'          => 0,
            'curah_hujan_mm' => 4500.50,
            'value_raw'      => '4.500,50',
            'status_data'    => 'sementara',
        ]);

        config(['bantul.rainfall_indicators' => [
            'Stasiun Pemantau' => ['instansi_code' => '10300', 'id_data' => ['1.03.0008', '1.03.0009']],
            'Pos Hujan BPP'    => ['instansi_code' => '20243', 'id_data' => ['9.29.0002']],
        ]]);

        $service = app(RainfallDataService::class);
        $service->getRainfallRecords(true);
        $meta = $service->getSourceMetadata();

        $this->assertSame(3, $service->getIndicatorCount());
        $this->assertSame(3, $meta['indicator_count']);
        $this->assertStringContainsString('2026', $meta['data_period']);

        $annual2026 = collect($service->getAnnualSummary(true))->firstWhere('tahun', '2026');
        $this->assertNotNull($annual2026);
        $this->assertSame('PARTIAL', $annual2026['year_status'], 'Satu record tahunan bukan tahun penuh.');

        $insights = $service->getInsightsMatrix();
        $this->assertNotEmpty($insights[0]['fakta']);
        $this->assertStringNotContainsString('2026', $insights[0]['fakta'], 'Tahun parsial tidak boleh diklaim sebagai puncak tahunan.');

        $geoStatus = $service->getGeospatialStatus();
        $this->assertSame('Risk', $geoStatus[0]['Layer']);
        $this->assertStringStartsWith('Kalurahan ', $geoStatus[1]['Layer']);
    }

    public function test_settlement_service_dynamically_detects_new_year_2026_without_hardcode(): void
    {
        FactPermukimanRawan::create([
            'kode_wilayah'             => '3402070',
            'nama_wilayah'             => 'Bantul',
            'level_wilayah'            => 'KAPANEWON',
            'tahun'                    => 2026,
            'luas_permukiman_rawan_ha' => 112.5000,
        ]);

        $service = app(VulnerableSettlementService::class);
        $years = $service->getDatabaseYears('KAPANEWON');

        $this->assertContains(2026, $years);
        $this->assertSame(2026, $service->getLatestYear('KAPANEWON'));

        $geoJson = $service->getKapanewonGeoJson(true);
        $meta = $service->getSourceMetadata();
        $this->assertStringContainsString('2026', $meta['data_period']);

        $bantulFeature = collect($geoJson['features'] ?? [])
            ->first(fn ($f) => ($f['properties']['wilayah'] ?? '') === 'Bantul');
        $this->assertNotNull($bantulFeature);
        $this->assertArrayHasKey('tahun_2026', $bantulFeature['properties']);
    }

    public function test_empty_rainfall_records_fallback_safely_without_crash(): void
    {
        FactCurahHujan::query()->delete();
        $emptyDir = sys_get_temp_dir().'/bantul_empty_rain_'.uniqid();
        @mkdir($emptyDir, 0755, true);

        $service = new RainfallDataService($emptyDir);
        $meta = $service->getSourceMetadata();
        $insights = $service->getInsightsMatrix();

        $this->assertNotEmpty($meta['data_period']);
        $this->assertCount(4, $insights);
        $this->assertNotEmpty($insights[0]['fakta']);

        @rmdir($emptyDir);
    }

    public function test_dashboard_controller_metadata_and_tabular_follow_2026_simulation_and_config(): void
    {
        FactPermukimanRawan::create([
            'kode_wilayah'             => '3402070',
            'nama_wilayah'             => 'Bantul',
            'level_wilayah'            => 'KAPANEWON',
            'tahun'                    => 2026,
            'luas_permukiman_rawan_ha' => 112.5000,
        ]);
        FactPermukimanRawan::create([
            'kode_wilayah'             => '3402070001',
            'nama_wilayah'             => 'Bantul',
            'level_wilayah'            => 'KALURAHAN',
            'tahun'                    => 2026,
            'luas_permukiman_rawan_ha' => 25.5000,
        ]);

        FactCurahHujanInterpolasi::create([
            'tingkat_wilayah'           => 'KALURAHAN',
            'wilayah'                   => 'Bantul',
            'kecamatan'                 => 'Bantul',
            'tahun'                     => 2026,
            'curah_hujan_estimasi_mm'   => 2600.00,
            'jarak_stasiun_terdekat_km' => 1.5,
            'jumlah_stasiun_pengamat'   => 10,
            'metode_estimasi'           => 'IDW_POWER_2',
            'status_estimasi'           => 'ESTIMASI_SPASIAL_TIDAK_RESMI',
            'generated_at'              => now(),
        ]);

        config(['bantul.rainfall_indicators' => [
            'Stasiun Pemantau' => ['instansi_code' => '10300', 'id_data' => ['1.03.0008', '1.03.0009']],
            'Pos Hujan BPP'    => ['instansi_code' => '20243', 'id_data' => ['9.29.0002']],
        ]]);

        $res = $this->getJson('/api/dashboard');
        $res->assertStatus(200);
        $res->assertJsonStructure([
            'sources' => ['kalurahan', 'kapanewon', 'settlementKalurahanLong', 'settlementKapanewonLong'],
            'analytics',
            'geospatial' => ['layers' => ['rainfall', 'risk', 'settlement', 'stations']],
            'stage6Quality',
            'limitations',
            'meta',
        ]);

        // Tabular mengikuti tahun terbaru (2026)
        $this->assertSame('2026', $res->json('sources.kalurahan.0.tahun'));
        $this->assertSame('2026', $res->json('sources.kapanewon.0.tahun'));

        // Data historis tetap tersedia di long format
        $this->assertNotEmpty($res->json('sources.settlementKalurahanLong'));

        // Metadata IDW mengikuti tahun 2026 dan 10 stasiun
        $this->assertSame('derived:idw_curah_hujan_tahunan_2026', $res->json('geospatial.layers.rainfall.typeName'));
        $this->assertSame('2026', $res->json('geospatial.layers.rainfall.period'));
        $this->assertStringContainsString('10 stasiun', $res->json('geospatial.layers.rainfall.method'));

        // featureCount permukiman adalah jumlah fitur geografis (DimKalurahan), bukan baris tahunan
        $this->assertSame(DimKalurahan::count(), $res->json('geospatial.layers.settlement.featureCount'));
        $this->assertStringContainsString('2026', $res->json('geospatial.layers.settlement.period'));

        // Jumlah indikator mengikuti config (3)
        $this->assertStringContainsString('3 indikator', $res->json('geospatial.layers.stations.method'));
        $this->assertSame(DimStasiun::count(), $res->json('geospatial.layers.stations.featureCount'));
        $this->assertSame(FactRisikoBanjir::count(), $res->json('geospatial.layers.risk.featureCount'));
    }

    public function test_layers_metadata_handles_empty_database_safely(): void
    {
        FactCurahHujanInterpolasi::query()->delete();
        FactPermukimanRawan::query()->delete();
        FactRisikoBanjir::query()->delete();
        DimStasiun::query()->delete();

        $res = $this->getJson('/api/geospatial/layers');
        $res->assertStatus(200);

        $this->assertSame('Belum tersedia', $res->json('layers.rainfall.period'));
        $this->assertSame(0, $res->json('layers.rainfall.featureCount'));
        $this->assertSame('Belum tersedia', $res->json('layers.settlement.period'));
        $this->assertSame(0, $res->json('layers.risk.featureCount'));
        $this->assertSame(0, $res->json('layers.stations.featureCount'));
    }
}
