<?php

namespace Tests\Feature;

use App\Models\DimKalurahan;
use App\Models\DimKapanewon;
use App\Models\DimStasiun;
use App\Models\FactCurahHujan;
use App\Models\FactPermukimanRawan;
use App\Models\FactRisikoBanjir;
use App\Services\FloodRiskService;
use App\Services\RainfallDataService;
use App\Services\RainfallStationService;
use App\Services\VulnerableSettlementService;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * DatabaseDrivenServicesTest
 *
 * Memverifikasi bahwa seluruh layanan data menggunakan database sebagai sumber utama (source_mode === 'DATABASE')
 * ketika data tersedia di DB, dan menyediakan fallback ke file/API jika DB kosong.
 */
class DatabaseDrivenServicesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Bersihkan cache sebelum setiap test agar tidak terjadi interferensi
        Cache::flush();

        if (FactRisikoBanjir::count() === 0 || DimStasiun::count() === 0 || DimKalurahan::count() === 0) {
            $this->artisan('bantul:import-geospatial');
        }
    }

    // ─────────────────────────────────────────────────────────────────────
    // 1. RainfallDataService
    // ─────────────────────────────────────────────────────────────────────

    public function test_rainfall_service_reads_from_database_when_data_available(): void
    {
        $count = FactCurahHujan::count();
        if ($count === 0) {
            $this->markTestSkipped('fact_curah_hujan kosong — skip.');
        }

        $service = new RainfallDataService();
        $records = $service->getRainfallRecords();
        $meta = $service->getSourceMetadata();

        $this->assertIsArray($records);
        $this->assertNotEmpty($records, 'RainfallDataService harus mengembalikan data dari DB.');
        $this->assertSame('DATABASE', $meta['source_mode'], 'source_mode harus DATABASE jika data tersedia di DB.');
        $this->assertFalse($meta['is_fallback'], 'is_fallback harus false saat baca dari DB.');
    }

    public function test_rainfall_records_have_required_keys(): void
    {
        $count = FactCurahHujan::count();
        if ($count === 0) {
            $this->markTestSkipped('fact_curah_hujan kosong — skip.');
        }

        $service = new RainfallDataService();
        $records = $service->getRainfallRecords();

        $this->assertNotEmpty($records);
        $first = $records[0];

        // Kunci yang digunakan oleh frontend dan endpoint dashboard
        $this->assertArrayHasKey('id_data', $first);
        $this->assertArrayHasKey('nama_stasiun', $first);
        $this->assertArrayHasKey('tahun', $first);
        $this->assertArrayHasKey('bulan', $first);
        $this->assertArrayHasKey('curah_hujan_mm', $first);
    }

    // ─────────────────────────────────────────────────────────────────────
    // 2. FloodRiskService
    // ─────────────────────────────────────────────────────────────────────

    public function test_flood_risk_service_reads_from_database_when_data_available(): void
    {
        $count = FactRisikoBanjir::count();
        if ($count === 0) {
            $this->markTestSkipped('fact_risiko_banjir kosong — skip.');
        }

        $service = new FloodRiskService();
        $geoJson = $service->getGeoJson(forceRefresh: true);
        $meta = $service->getSourceMetadata();

        $this->assertIsArray($geoJson);
        $this->assertSame('FeatureCollection', $geoJson['type']);
        $this->assertNotEmpty($geoJson['features'], 'FloodRiskService harus mengembalikan features dari DB.');
        $this->assertCount($count, $geoJson['features'], "Jumlah features harus cocok dengan $count record di DB.");
        $this->assertSame('DATABASE', $meta['source_mode']);
        $this->assertFalse($meta['is_fallback']);
    }

    public function test_flood_risk_features_have_valid_geojson_structure(): void
    {
        $count = FactRisikoBanjir::count();
        if ($count === 0) {
            $this->markTestSkipped('fact_risiko_banjir kosong — skip.');
        }

        $service = new FloodRiskService();
        $geoJson = $service->getGeoJson(forceRefresh: true);

        $feature = $geoJson['features'][0];
        $this->assertSame('Feature', $feature['type']);
        $this->assertArrayHasKey('geometry', $feature);
        $this->assertArrayHasKey('properties', $feature);
        $this->assertNotNull($feature['geometry'], 'Geometry tidak boleh null.');
        $this->assertArrayHasKey('coordinates', $feature['geometry']);
    }

    // ─────────────────────────────────────────────────────────────────────
    // 3. VulnerableSettlementService
    // ─────────────────────────────────────────────────────────────────────

    public function test_settlement_service_reads_kalurahan_from_database(): void
    {
        $count = DimKalurahan::count();
        if ($count === 0) {
            $this->markTestSkipped('dim_kalurahan kosong — skip.');
        }

        $service = new VulnerableSettlementService();
        $geoJson = $service->getKalurahanGeoJson(forceRefresh: true);
        $meta = $service->getSourceMetadata();

        $this->assertIsArray($geoJson);
        $this->assertSame('FeatureCollection', $geoJson['type']);
        $this->assertNotEmpty($geoJson['features']);
        $this->assertSame('DATABASE', $meta['source_mode']);
        $this->assertFalse($meta['is_fallback']);
    }

    public function test_settlement_service_reads_kapanewon_from_database(): void
    {
        $count = DimKapanewon::count();
        if ($count === 0) {
            $this->markTestSkipped('dim_kapanewon kosong — skip.');
        }

        $service = new VulnerableSettlementService();
        $geoJson = $service->getKapanewonGeoJson(forceRefresh: true);
        $meta = $service->getSourceMetadata();

        $this->assertIsArray($geoJson);
        $this->assertSame('FeatureCollection', $geoJson['type']);
        $this->assertNotEmpty($geoJson['features']);
        $this->assertSame($count, count($geoJson['features']));
        $this->assertSame('DATABASE', $meta['source_mode']);
        $this->assertFalse($meta['is_fallback']);
    }

    public function test_kalurahan_features_have_tahun_properties(): void
    {
        $count = DimKalurahan::count();
        if ($count === 0) {
            $this->markTestSkipped('dim_kalurahan kosong — skip.');
        }

        $service = new VulnerableSettlementService();
        $geoJson = $service->getKalurahanGeoJson(forceRefresh: true);

        $feature = $geoJson['features'][0];
        $props = $feature['properties'];

        // Harus memiliki property 'wilayah' (digunakan oleh getKalurahanLong, dll.)
        $this->assertArrayHasKey('wilayah', $props);
        // Harus memiliki minimal satu tahun property
        $hasTahun = false;
        foreach ($props as $k => $v) {
            if (str_starts_with($k, 'tahun_')) {
                $hasTahun = true;
                break;
            }
        }
        $this->assertTrue($hasTahun, 'Kalurahan feature harus memiliki setidaknya satu property tahun_YYYY.');
    }

    public function test_settlement_tabular_long_format_works_from_database(): void
    {
        $kalCount = DimKalurahan::count();
        if ($kalCount === 0) {
            $this->markTestSkipped('dim_kalurahan kosong — skip.');
        }

        $service = new VulnerableSettlementService();
        $long = $service->getKalurahanLong(forceRefresh: true);

        $this->assertIsArray($long);
        $this->assertNotEmpty($long);

        // Setiap baris harus memiliki kunci wajib
        $first = $long[0];
        $this->assertArrayHasKey('wilayah', $first);
        $this->assertArrayHasKey('tahun', $first);
        $this->assertArrayHasKey('level_wilayah', $first);
        $this->assertSame('KALURAHAN', $first['level_wilayah']);
    }

    // ─────────────────────────────────────────────────────────────────────
    // 4. RainfallStationService
    // ─────────────────────────────────────────────────────────────────────

    public function test_station_service_reads_from_database_when_data_available(): void
    {
        $count = DimStasiun::count();
        if ($count === 0) {
            $this->markTestSkipped('dim_stasiun kosong — skip.');
        }

        $service = new RainfallStationService();
        $geoJson = $service->getStationsGeoJson(forceRefresh: true);
        $meta = $service->getSourceMetadata();

        $this->assertIsArray($geoJson);
        $this->assertSame('FeatureCollection', $geoJson['type']);
        $this->assertCount($count, $geoJson['features'], "Harus ada $count stasiun dari DB.");
        $this->assertSame('DATABASE', $meta['source_mode']);
        $this->assertFalse($meta['is_fallback']);
    }

    public function test_station_features_have_point_geometry(): void
    {
        $count = DimStasiun::count();
        if ($count === 0) {
            $this->markTestSkipped('dim_stasiun kosong — skip.');
        }

        $service = new RainfallStationService();
        $geoJson = $service->getStationsGeoJson(forceRefresh: true);

        foreach ($geoJson['features'] as $idx => $feature) {
            $this->assertSame('Point', $feature['geometry']['type'], "Feature $idx harus bergeometri Point.");
            $this->assertCount(2, $feature['geometry']['coordinates'], "Feature $idx harus memiliki [lng, lat].");
        }
    }

    public function test_station_features_have_valid_properties(): void
    {
        $count = DimStasiun::count();
        if ($count === 0) {
            $this->markTestSkipped('dim_stasiun kosong — skip.');
        }

        $service = new RainfallStationService();
        $geoJson = $service->getStationsGeoJson(forceRefresh: true);

        $first = $geoJson['features'][0];
        $this->assertArrayHasKey('namobj', $first['properties']);
        $this->assertArrayHasKey('nama_stasiun', $first['properties']);
        $this->assertNotEmpty($first['properties']['namobj']);
    }

    public function test_station_tabular_format_works_from_database(): void
    {
        $count = DimStasiun::count();
        if ($count === 0) {
            $this->markTestSkipped('dim_stasiun kosong — skip.');
        }

        $service = new RainfallStationService();
        $tabular = $service->getStationsTabular(forceRefresh: true);

        $this->assertIsArray($tabular);
        $this->assertCount($count, $tabular);

        $first = $tabular[0];
        $this->assertArrayHasKey('namobj', $first);
        $this->assertArrayHasKey('nama_stasiun', $first);
        $this->assertArrayHasKey('longitude', $first);
        $this->assertArrayHasKey('latitude', $first);
    }

    // ─────────────────────────────────────────────────────────────────────
    // 5. Source Mode di API endpoint
    // ─────────────────────────────────────────────────────────────────────

    public function test_dashboard_api_returns_database_as_source_for_all_services(): void
    {
        $hasCurahHujan = FactCurahHujan::exists();
        $hasRisiko = FactRisikoBanjir::exists();
        $hasKalurahan = DimKalurahan::exists();
        $hasStasiun = DimStasiun::exists();

        if (! $hasCurahHujan && ! $hasRisiko && ! $hasKalurahan && ! $hasStasiun) {
            $this->markTestSkipped('Semua tabel DB kosong — skip.');
        }

        Cache::flush();
        $response = $this->getJson('/api/dashboard');
        $response->assertStatus(200);

        $json = $response->json();
        $sources = $json['meta']['sources'] ?? [];

        // Semua service yang datanya ada di DB harus melaporkan source_mode = DATABASE
        if ($hasCurahHujan && isset($sources['rainfall'])) {
            $this->assertSame('DATABASE', $sources['rainfall']['source_mode'],
                'rainfall source_mode harus DATABASE');
        }
        if ($hasRisiko && isset($sources['risk'])) {
            $this->assertSame('DATABASE', $sources['risk']['source_mode'],
                'risk source_mode harus DATABASE');
        }
        if ($hasKalurahan && isset($sources['settlement'])) {
            $this->assertSame('DATABASE', $sources['settlement']['source_mode'],
                'settlement source_mode harus DATABASE');
        }
        if ($hasStasiun && isset($sources['stations'])) {
            $this->assertSame('DATABASE', $sources['stations']['source_mode'],
                'stations source_mode harus DATABASE');
        }
    }
}

