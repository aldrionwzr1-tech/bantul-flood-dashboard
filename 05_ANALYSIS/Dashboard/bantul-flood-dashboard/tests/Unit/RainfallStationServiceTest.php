<?php

namespace Tests\Unit;

use App\Services\RainfallStationService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class RainfallStationServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        Cache::forget('geoserver_wfs_rainfall_stations_geojson');
        parent::tearDown();
    }

    public function test_wfs_url_formatting_ensures_epsg4326(): void
    {
        $service = new RainfallStationService(
            'https://geoportal.bantulkab.go.id/geoserver/ows?outputFormat=json&request=GetFeature&service=WFS&typename=geonode%3Aposhujan_pt_5k'
        );

        $url = $service->getWfsUrl();
        $this->assertStringContainsString('srsName=EPSG:4326', $url);
        $this->assertStringContainsString('srs=EPSG:4326', $url);
        $this->assertStringContainsString('geonode%3Aposhujan_pt_5k', $url);
    }

    public function test_validate_geojson_accepts_valid_point_feature_collection(): void
    {
        $service = new RainfallStationService();
        $validData = [
            'type' => 'FeatureCollection',
            'crs' => [
                'type' => 'name',
                'properties' => ['name' => 'urn:ogc:def:crs:EPSG::4326'],
            ],
            'features' => [
                [
                    'type' => 'Feature',
                    'id' => 'poshujan_pt_5k.1',
                    'geometry' => [
                        'type' => 'Point',
                        'coordinates' => [110.37551, -7.85898],
                    ],
                    'properties' => [
                        'ogc_fid' => 1,
                        'objectid' => 1,
                        'namobj' => 'Stasiun Gandok',
                        'fcode' => 'ZI01080160',
                    ],
                ],
            ],
        ];

        $service->validateGeoJson($validData);
        $this->assertTrue(true);
    }

    public function test_validate_geojson_rejects_invalid_type(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Respon WFS Stasiun Hujan bukan merupakan FeatureCollection GeoJSON yang valid.');

        $service = new RainfallStationService();
        $service->validateGeoJson(['type' => 'GeometryCollection', 'features' => []]);
    }

    public function test_validate_geojson_rejects_empty_features(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Fitur stasiun hujan pada FeatureCollection WFS kosong.');

        $service = new RainfallStationService();
        $service->validateGeoJson(['type' => 'FeatureCollection', 'features' => []]);
    }

    public function test_validate_geojson_rejects_non_point_geometry(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Geometri stasiun index 0 harus berupa Point.');

        $service = new RainfallStationService();
        $service->validateGeoJson([
            'type' => 'FeatureCollection',
            'features' => [
                [
                    'type' => 'Feature',
                    'geometry' => [
                        'type' => 'Polygon',
                        'coordinates' => [[[110.3, -7.8], [110.4, -7.8], [110.4, -7.9], [110.3, -7.8]]],
                    ],
                    'properties' => ['namobj' => 'Stasiun A'],
                ],
            ],
        ]);
    }

    public function test_validate_geojson_rejects_out_of_bound_coordinates(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('berada di luar batas wilayah Kabupaten Bantul');

        $service = new RainfallStationService();
        $service->validateGeoJson([
            'type' => 'FeatureCollection',
            'features' => [
                [
                    'type' => 'Feature',
                    'geometry' => [
                        'type' => 'Point',
                        'coordinates' => [106.827153, -6.175392], // Monas Jakarta
                    ],
                    'properties' => ['namobj' => 'Stasiun Jakarta'],
                ],
            ],
        ]);
    }

    public function test_validate_geojson_rejects_missing_station_name(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Atribut identitas nama stasiun ('namobj') tidak ditemukan");

        $service = new RainfallStationService();
        $service->validateGeoJson([
            'type' => 'FeatureCollection',
            'features' => [
                [
                    'type' => 'Feature',
                    'geometry' => [
                        'type' => 'Point',
                        'coordinates' => [110.37551, -7.85898],
                    ],
                    'properties' => ['objectid' => 1],
                ],
            ],
        ]);
    }

    public function test_validate_geojson_rejects_non_4326_crs(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('CRS WFS bukan EPSG:4326');

        $service = new RainfallStationService();
        $service->validateGeoJson([
            'type' => 'FeatureCollection',
            'crs' => [
                'type' => 'name',
                'properties' => ['name' => 'urn:ogc:def:crs:EPSG::3857'],
            ],
            'features' => [
                [
                    'geometry' => ['type' => 'Point', 'coordinates' => [110.37, -7.85]],
                    'properties' => ['namobj' => 'Stasiun A'],
                ],
            ],
        ]);
    }

    public function test_normalize_station_properties_ensures_nama_stasiun_and_preserves_namobj(): void
    {
        $service = new RainfallStationService();
        $geoJson = [
            'type' => 'FeatureCollection',
            'features' => [
                [
                    'id' => 'poshujan_pt_5k.1',
                    'geometry' => ['type' => 'Point', 'coordinates' => [110.37551, -7.85898]],
                    'properties' => [
                        'ogc_fid' => 1,
                        'namobj' => 'Stasiun Gandok',
                    ],
                ],
            ],
        ];

        $normalized = $service->normalizeStationProperties($geoJson);
        $this->assertSame('Stasiun Gandok', $normalized['features'][0]['properties']['namobj']);
        $this->assertSame('Stasiun Gandok', $normalized['features'][0]['properties']['nama_stasiun']);
    }

    public function test_get_stations_tabular_extracts_all_actual_coordinates(): void
    {
        Http::fake([
            '*geonode*poshujan_pt_5k*' => Http::response([
                'type' => 'FeatureCollection',
                'crs' => ['type' => 'name', 'properties' => ['name' => 'EPSG:4326']],
                'features' => [
                    [
                        'id' => 'poshujan_pt_5k.1',
                        'geometry' => ['type' => 'Point', 'coordinates' => [110.37551, -7.85898]],
                        'properties' => [
                            'ogc_fid' => 1,
                            'objectid' => 1,
                            'namobj' => 'Stasiun Gandok',
                            'fcode' => 'ZI01080160',
                        ],
                    ],
                    [
                        'id' => 'poshujan_pt_5k.2',
                        'geometry' => ['type' => 'Point', 'coordinates' => [110.34602, -7.8439]],
                        'properties' => [
                            'ogc_fid' => 2,
                            'objectid' => 2,
                            'namobj' => 'Stasiun Nyemengan',
                            'fcode' => 'ZI01080160',
                        ],
                    ],
                ],
            ], 200),
        ]);

        $service = new RainfallStationService();
        $rows = $service->getStationsTabular(forceRefresh: true);

        $this->assertCount(2, $rows);
        $this->assertSame('poshujan_pt_5k.1', $rows[0]['station_id']);
        $this->assertSame('Stasiun Gandok', $rows[0]['namobj']);
        $this->assertSame('110.37551', $rows[0]['longitude']);
        $this->assertSame('-7.85898', $rows[0]['latitude']);
        $this->assertSame('VALID_EPSG_4326', $rows[0]['status_koordinat']);

        $this->assertSame('poshujan_pt_5k.2', $rows[1]['station_id']);
        $this->assertSame('Stasiun Nyemengan', $rows[1]['namobj']);
        $this->assertSame('110.34602', $rows[1]['longitude']);
        $this->assertSame('-7.8439', $rows[1]['latitude']);
    }

    public function test_fallback_mechanism_uses_local_geojson_when_api_fails(): void
    {
        Http::fake([
            '*' => Http::response(null, 500),
        ]);

        $service = new RainfallStationService();
        $geoJson = $service->getStationsGeoJson(forceRefresh: true);

        $this->assertSame('FeatureCollection', $geoJson['type']);
        $this->assertCount(9, $geoJson['features']);
        $this->assertSame('Stasiun Gandok', $geoJson['features'][0]['properties']['namobj']);
    }

    public function test_get_stations_geojson_string_returns_valid_json(): void
    {
        $service = new RainfallStationService();
        $jsonStr = $service->getStationsGeoJsonString();

        $this->assertJson($jsonStr);
        $data = json_decode($jsonStr, true);
        $this->assertSame('FeatureCollection', $data['type']);
        $this->assertCount(9, $data['features']);
    }
}
