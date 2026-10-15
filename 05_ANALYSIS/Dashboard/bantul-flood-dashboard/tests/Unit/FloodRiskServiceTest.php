<?php

namespace Tests\Unit;

use App\Services\FloodRiskService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class FloodRiskServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        Cache::forget('geoserver_wfs_risk_geojson');
        parent::tearDown();
    }

    public function test_wfs_url_ensures_epsg4326_crs(): void
    {
        $service = new FloodRiskService('https://geoportal.bantulkab.go.id/geoserver/ows?service=WFS&version=1.0.0&request=GetFeature&typeName=geonode:trisk_banjir&outputFormat=application/json');
        $url = $service->getWfsUrlWithCrs();

        $this->assertStringContainsString('srsName=EPSG:4326', $url);
        $this->assertStringContainsString('typeName=geonode:trisk_banjir', $url);
    }

    public function test_validate_geojson_accepts_valid_feature_collection(): void
    {
        $service = new FloodRiskService();
        $validData = [
            'type' => 'FeatureCollection',
            'features' => [
                [
                    'type' => 'Feature',
                    'geometry' => [
                        'type' => 'MultiPolygon',
                        'coordinates' => [[[[110.34, -7.81], [110.35, -7.81], [110.35, -7.82], [110.34, -7.81]]]],
                    ],
                    'properties' => [
                        'ogc_fid' => 1,
                        'desa' => 'Ngestiharjo',
                        'kecamatan' => 'Kasihan',
                        'kode_desa' => 2150004,
                        'kode_kec' => 3402150,
                        'trisk' => 5,
                        'skor_trisk' => 3,
                    ],
                ],
            ],
        ];

        // Should not throw
        $service->validateGeoJson($validData);
        $this->assertTrue(true);
    }

    public function test_validate_geojson_rejects_invalid_type(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Respon WFS bukan merupakan FeatureCollection GeoJSON yang valid.');

        $service = new FloodRiskService();
        $service->validateGeoJson(['type' => 'InvalidType', 'features' => []]);
    }

    public function test_validate_geojson_rejects_empty_features(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Fitur risiko banjir pada FeatureCollection WFS kosong.');

        $service = new FloodRiskService();
        $service->validateGeoJson(['type' => 'FeatureCollection', 'features' => []]);
    }

    public function test_validate_geojson_rejects_missing_mandatory_props(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Atribut wajib 'desa' tidak ditemukan");

        $service = new FloodRiskService();
        $service->validateGeoJson([
            'type' => 'FeatureCollection',
            'features' => [
                [
                    'geometry' => ['coordinates' => [1]],
                    'properties' => [
                        'kecamatan' => 'Kasihan',
                    ],
                ],
            ],
        ]);
    }

    public function test_transform_to_risk_records_preserves_grain_and_keys(): void
    {
        $service = new FloodRiskService();
        $sampleGeoJson = [
            'type' => 'FeatureCollection',
            'features' => [
                [
                    'properties' => [
                        'ogc_fid' => 1,
                        'desa' => 'Ngestiharjo',
                        'kecamatan' => 'Kasihan',
                        'kode_desa' => 2150004,
                        'kode_kec' => 3402150,
                        'trisk' => 5,
                        'skor_trisk' => 3,
                    ],
                ],
                [
                    'properties' => [
                        'ogc_fid' => 2,
                        'desa' => 'Karang Tengah',
                        'kecamatan' => 'Imogiri',
                        'kode_desa' => 2090004,
                        'kode_kec' => 3402090,
                        'trisk' => 2,
                        'skor_trisk' => 1,
                    ],
                ],
            ],
        ];

        $validKalurahan = ['Ngestiharjo'];
        $records = $service->transformToRiskRecords($sampleGeoJson, $validKalurahan);

        $this->assertCount(2, $records);
        $this->assertSame('RISK_0001', $records[0]['risk_record_id']);
        $this->assertSame('Ngestiharjo', $records[0]['desa']);
        $this->assertSame('ngestiharjo', $records[0]['key_desa']);
        $this->assertSame('ngestiharjo', $records[0]['key_region']);
        $this->assertSame('MATCHED', $records[0]['status_match_kalurahan']);

        $this->assertSame('RISK_0002', $records[1]['risk_record_id']);
        $this->assertSame('Karang Tengah', $records[1]['desa']);
        $this->assertSame('karang tengah', $records[1]['key_desa']);
        $this->assertSame('', $records[1]['key_region']);
        $this->assertSame('UNMATCHED', $records[1]['status_match_kalurahan']);
    }

    public function test_get_risk_kapanewon_analytics_aggregates_scores(): void
    {
        Http::fake([
            '*geonode*trisk_banjir*' => Http::response([
                'type' => 'FeatureCollection',
                'features' => [
                    [
                        'geometry' => ['coordinates' => [[[[110, -7]]]]],
                        'properties' => ['desa' => 'Desa A', 'kecamatan' => 'Jetis', 'kode_desa' => 1, 'kode_kec' => 1, 'trisk' => 5, 'skor_trisk' => 3],
                    ],
                    [
                        'geometry' => ['coordinates' => [[[[110, -7]]]]],
                        'properties' => ['desa' => 'Desa B', 'kecamatan' => 'Jetis', 'kode_desa' => 2, 'kode_kec' => 1, 'trisk' => 3, 'skor_trisk' => 2],
                    ],
                    [
                        'geometry' => ['coordinates' => [[[[110, -7]]]]],
                        'properties' => ['desa' => 'Desa C', 'kecamatan' => 'Sedayu', 'kode_desa' => 3, 'kode_kec' => 2, 'trisk' => 2, 'skor_trisk' => 1],
                    ],
                ],
            ], 200),
        ]);

        $service = new FloodRiskService();
        $analytics = $service->getRiskKapanewonAnalytics(forceRefresh: true);

        $this->assertCount(2, $analytics);
        $this->assertSame('jetis', $analytics[0]['kapanewon']);
        $this->assertSame('2.5', $analytics[0]['skor_risiko_deskriptif']);
        $this->assertSame('sedayu', $analytics[1]['kapanewon']);
        $this->assertSame('1', $analytics[1]['skor_risiko_deskriptif']);
    }

    public function test_get_risk_class_analytics_counts_class_frequencies(): void
    {
        Http::fake([
            '*geonode*trisk_banjir*' => Http::response([
                'type' => 'FeatureCollection',
                'features' => [
                    ['geometry' => ['coordinates' => [[[[110, -7]]]]], 'properties' => ['desa' => 'A', 'kecamatan' => 'Jetis', 'kode_desa' => 1, 'kode_kec' => 1, 'trisk' => 2, 'skor_trisk' => 1]],
                    ['geometry' => ['coordinates' => [[[[110, -7]]]]], 'properties' => ['desa' => 'B', 'kecamatan' => 'Jetis', 'kode_desa' => 2, 'kode_kec' => 1, 'trisk' => 2, 'skor_trisk' => 1]],
                    ['geometry' => ['coordinates' => [[[[110, -7]]]]], 'properties' => ['desa' => 'C', 'kecamatan' => 'Sedayu', 'kode_desa' => 3, 'kode_kec' => 2, 'trisk' => 5, 'skor_trisk' => 3]],
                ],
            ], 200),
        ]);

        $service = new FloodRiskService();
        $classes = $service->getRiskClassAnalytics(forceRefresh: true);

        $this->assertCount(2, $classes);
        $this->assertSame('2', $classes[0]['trisk']);
        $this->assertSame('2.0', $classes[0]['jumlah_record_eda']);
        $this->assertSame('5', $classes[1]['trisk']);
        $this->assertSame('1.0', $classes[1]['jumlah_record_eda']);
    }

    public function test_get_risk_kapanewon_class_distribution(): void
    {
        Http::fake([
            '*geonode*trisk_banjir*' => Http::response([
                'type' => 'FeatureCollection',
                'features' => [
                    ['geometry' => ['coordinates' => [[[[110, -7]]]]], 'properties' => ['desa' => 'A', 'kecamatan' => 'Jetis', 'kode_desa' => 1, 'kode_kec' => 1, 'trisk' => 2, 'skor_trisk' => 1]],
                    ['geometry' => ['coordinates' => [[[[110, -7]]]]], 'properties' => ['desa' => 'B', 'kecamatan' => 'Jetis', 'kode_desa' => 2, 'kode_kec' => 1, 'trisk' => 2, 'skor_trisk' => 1]],
                    ['geometry' => ['coordinates' => [[[[110, -7]]]]], 'properties' => ['desa' => 'C', 'kecamatan' => 'Sedayu', 'kode_desa' => 3, 'kode_kec' => 2, 'trisk' => 5, 'skor_trisk' => 3]],
                ],
            ], 200),
        ]);

        $service = new FloodRiskService();
        $dist = $service->getRiskKapanewonClassDistribution(forceRefresh: true);

        $this->assertCount(2, $dist);
        $this->assertSame('jetis', $dist[0]['key_kapanewon']);
        $this->assertSame('Jetis', $dist[0]['kecamatan']);
        $this->assertSame('2', $dist[0]['trisk']);
        $this->assertSame(2, $dist[0]['jumlah_record']);

        $this->assertSame('sedayu', $dist[1]['key_kapanewon']);
        $this->assertSame('Sedayu', $dist[1]['kecamatan']);
        $this->assertSame('5', $dist[1]['trisk']);
        $this->assertSame(1, $dist[1]['jumlah_record']);
    }

    public function test_get_risk_kalurahan_summary(): void
    {
        Http::fake([
            '*geonode*trisk_banjir*' => Http::response([
                'type' => 'FeatureCollection',
                'features' => [
                    ['geometry' => ['coordinates' => [[[[110, -7]]]]], 'properties' => ['desa' => 'Argodadi', 'kecamatan' => 'Sedayu', 'kode_desa' => 1, 'kode_kec' => 1, 'trisk' => 2, 'skor_trisk' => 1]],
                    ['geometry' => ['coordinates' => [[[[110, -7]]]]], 'properties' => ['desa' => 'Argodadi', 'kecamatan' => 'Sedayu', 'kode_desa' => 1, 'kode_kec' => 1, 'trisk' => 3, 'skor_trisk' => 1]],
                    ['geometry' => ['coordinates' => [[[[110, -7]]]]], 'properties' => ['desa' => 'Bangunjiwo', 'kecamatan' => 'Kasihan', 'kode_desa' => 2, 'kode_kec' => 2, 'trisk' => 5, 'skor_trisk' => 3]],
                ],
            ], 200),
        ]);

        $service = new FloodRiskService();
        $summary = $service->getRiskKalurahanSummary(forceRefresh: true);

        $this->assertCount(2, $summary);
        $this->assertSame('Argodadi', $summary[0]['wilayah_kalurahan']);
        $this->assertSame('2', $summary[0]['risk_record_count']);
        $this->assertSame('2', $summary[0]['trisk_unique']);
        $this->assertSame('1', $summary[0]['skor_trisk_unique']);
        $this->assertSame('2 | 3', $summary[0]['trisk_values']);
        $this->assertSame('1', $summary[0]['skor_trisk_values']);
        $this->assertSame('MULTI_VALUE_PERLU_ATURAN', $summary[0]['status_risk_summary']);

        $this->assertSame('Bangunjiwo', $summary[1]['wilayah_kalurahan']);
        $this->assertSame('1', $summary[1]['risk_record_count']);
        $this->assertSame('SINGLE_RECORD', $summary[1]['status_risk_summary']);
    }
}
