<?php

namespace Tests\Unit;

use App\Services\VulnerableSettlementService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class VulnerableSettlementServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        Cache::forget('geoserver_wfs_settlement_kalurahan_geojson');
        Cache::forget('geoserver_wfs_settlement_kapanewon_geojson');
        parent::tearDown();
    }

    public function test_wfs_url_formatting_ensures_epsg4326(): void
    {
        $service = new VulnerableSettlementService(
            kalurahanUrl: 'https://geoportal.bantulkab.go.id/geoserver/statistik/ows?service=WFS&typeName=stk_kalurahan',
            kapanewonUrl: 'https://geoportal.bantulkab.go.id/geoserver/statistik/ows?service=WFS&typeName=stk_kapanewon'
        );

        $this->assertStringContainsString('srsName=EPSG:4326', $service->getKalurahanWfsUrl());
        $this->assertStringContainsString('srsName=EPSG:4326', $service->getKapanewonWfsUrl());
    }

    public function test_validate_geojson_accepts_valid_feature_collection(): void
    {
        $service = new VulnerableSettlementService();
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
                        'wilayah' => 'Bambanglipuro',
                        'objectid' => 1,
                        'tahun_2023' => 36.0,
                    ],
                ],
            ],
        ];

        $service->validateGeoJson($validData, 'Kapanewon');
        $this->assertTrue(true);
    }

    public function test_validate_geojson_rejects_invalid_type(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Respon WFS Test bukan merupakan FeatureCollection yang valid.');

        $service = new VulnerableSettlementService();
        $service->validateGeoJson(['type' => 'Topology', 'features' => []], 'Test');
    }

    public function test_validate_geojson_rejects_empty_features(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Fitur WFS Test kosong.');

        $service = new VulnerableSettlementService();
        $service->validateGeoJson(['type' => 'FeatureCollection', 'features' => []], 'Test');
    }

    public function test_validate_geojson_rejects_missing_wilayah_property(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Atribut wajib 'wilayah' tidak ditemukan");

        $service = new VulnerableSettlementService();
        $service->validateGeoJson([
            'type' => 'FeatureCollection',
            'features' => [
                [
                    'geometry' => ['coordinates' => [[[[110, -7], [110, -7]]]]],
                    'properties' => ['objectid' => 1],
                ],
            ],
        ], 'Test');
    }

    public function test_tabular_transformation_extracts_correct_fields(): void
    {
        Http::fake([
            '*stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kalurahan*' => Http::response([
                'type' => 'FeatureCollection',
                'features' => [
                    [
                        'id' => 'stk_kalurahan.1',
                        'geometry' => ['coordinates' => [[[[110, -7], [110, -7]]]]],
                        'properties' => [
                            'wilayah' => 'Argodadi',
                            'objectid' => 1,
                            'namobj' => 'Argodadi',
                            'fcode' => 'BA03080040',
                            'remark' => 'OK',
                            'metadata' => 'TASWIL',
                            'srs_id' => 'SRGI 2013',
                            'tahun_2023' => 12.5,
                        ],
                    ],
                ],
            ], 200),
        ]);

        $service = new VulnerableSettlementService();
        $rows = $service->getKalurahanTabular(2023, forceRefresh: true);

        $this->assertCount(1, $rows);
        $this->assertSame('Argodadi', $rows[0]['wilayah']);
        $this->assertSame('tahun_2023', $rows[0]['kolom_tahun']);
        $this->assertSame('12.5', $rows[0]['luas_permukiman']);
        $this->assertSame('VALID', $rows[0]['geometry_status']);
    }

    public function test_long_unpivot_generates_nine_rows_per_feature(): void
    {
        Http::fake([
            '*stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kapanewon*' => Http::response([
                'type' => 'FeatureCollection',
                'features' => [
                    [
                        'id' => 'stk_kapanewon.1',
                        'geometry' => ['coordinates' => [[[[110, -7], [110, -7]]]]],
                        'properties' => [
                            'wilayah' => 'Bambanglipuro',
                            'tahun_2016' => null,
                            'tahun_2020' => 36.0,
                            'tahun_2023' => 36.0,
                            'tahun_2024' => 36.0,
                        ],
                    ],
                ],
            ], 200),
        ]);

        $service = new VulnerableSettlementService();
        $long = $service->getKapanewonLong(forceRefresh: true);

        $this->assertCount(9, $long);
        $this->assertSame('2016', $long[0]['tahun']);
        $this->assertSame('', $long[0]['luas_permukiman_raw']);
        $this->assertSame('2020', $long[4]['tahun']);
        $this->assertSame('36', $long[4]['luas_permukiman_raw']);
        $this->assertSame('KAPANEWON', $long[4]['level_wilayah']);
    }

    public function test_annual_summary_avoids_double_counting_by_using_only_kapanewon(): void
    {
        Http::fake([
            '*stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kapanewon*' => Http::response([
                'type' => 'FeatureCollection',
                'features' => [
                    [
                        'geometry' => ['coordinates' => [[[[110, -7]]]]],
                        'properties' => [
                            'wilayah' => 'Kecamatan A',
                            'tahun_2020' => 100.0,
                            'tahun_2021' => 110.0,
                            'tahun_2022' => 120.0,
                            'tahun_2023' => 130.0,
                        ],
                    ],
                    [
                        'geometry' => ['coordinates' => [[[[110, -7]]]]],
                        'properties' => [
                            'wilayah' => 'Kecamatan B',
                            'tahun_2020' => 50.0,
                            'tahun_2021' => 60.0,
                            'tahun_2022' => 70.0,
                            'tahun_2023' => 80.0,
                        ],
                    ],
                ],
            ], 200),
        ]);

        $service = new VulnerableSettlementService();
        $summary = $service->getSettlementAnnualSummary(forceRefresh: true);

        $this->assertCount(4, $summary);
        // Year 2020: 100 + 50 = 150
        $this->assertSame('2020', $summary[0]['tahun']);
        $this->assertSame('150', $summary[0]['total_nilai']);
        $this->assertSame('2', $summary[0]['jumlah_record']);
        $this->assertSame('75', $summary[0]['mean_nilai']);
    }

    public function test_trend_calculation_computes_percentage_change_correctly(): void
    {
        Http::fake([
            '*stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kapanewon*' => Http::response([
                'type' => 'FeatureCollection',
                'features' => [
                    [
                        'geometry' => ['coordinates' => [[[[110, -7]]]]],
                        'properties' => [
                            'wilayah' => 'Kecamatan A',
                            'tahun_2020' => 100.0,
                            'tahun_2021' => 120.0,
                            'tahun_2022' => 120.0,
                            'tahun_2023' => 90.0,
                        ],
                    ],
                ],
            ], 200),
        ]);

        $service = new VulnerableSettlementService();
        $trend = $service->getSettlementTrend(forceRefresh: true);

        $this->assertCount(4, $trend);
        $this->assertSame('', $trend[0]['perubahan_vs_tahun_sebelumnya_pct']);
        $this->assertSame('20', $trend[1]['perubahan_vs_tahun_sebelumnya_pct']); // 120 vs 100 = +20%
        $this->assertSame('0', $trend[2]['perubahan_vs_tahun_sebelumnya_pct']);  // 120 vs 120 = 0%
        $this->assertSame('-25', $trend[3]['perubahan_vs_tahun_sebelumnya_pct']); // 90 vs 120 = -25%
    }

    public function test_completeness_formats_zero_percentage_as_single_decimal(): void
    {
        Http::fake([
            '*stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kapanewon*' => Http::response([
                'type' => 'FeatureCollection',
                'features' => [
                    [
                        'geometry' => ['coordinates' => [[[[110, -7]]]]],
                        'properties' => [
                            'wilayah' => 'Kecamatan A',
                            'tahun_2016' => null,
                            'tahun_2020' => 50.0,
                        ],
                    ],
                ],
            ], 200),
        ]);

        $service = new VulnerableSettlementService();
        $completeness = $service->getSettlementCompleteness(forceRefresh: true);

        $this->assertCount(9, $completeness);
        $this->assertSame('0.0', $completeness[0]['valid_pct']); // 2016
        $this->assertSame('100', $completeness[4]['valid_pct']); // 2020
    }

    public function test_fallback_mechanism_uses_local_geojson_when_api_fails(): void
    {
        Http::fake([
            '*' => Http::response(null, 500),
        ]);

        $service = new VulnerableSettlementService();
        $geoJson = $service->getKalurahanGeoJson(forceRefresh: true);

        $this->assertSame('FeatureCollection', $geoJson['type']);
        $this->assertCount(75, $geoJson['features']);
    }

    public function test_get_settlement_layer_geojson_string_returns_valid_json(): void
    {
        $service = new VulnerableSettlementService();
        $jsonStr = $service->getSettlementLayerGeoJsonString();

        $this->assertJson($jsonStr);
        $data = json_decode($jsonStr, true);
        $this->assertSame('FeatureCollection', $data['type']);
        $this->assertCount(75, $data['features']);
    }
}
