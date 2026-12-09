<?php

namespace Tests\Feature;

use Tests\TestCase;

class GeospatialLayersTest extends TestCase
{
    public function test_layers_metadata_returns_four_independent_layers(): void
    {
        $response = $this->getJson('/api/geospatial/layers');

        $expectedKeys = [
            'id', 'title', 'shortName', 'source', 'typeName', 'featureCount',
            'status', 'statusLabel', 'dataCategory', 'period', 'dataFormat',
            'crs', 'geometryType', 'unit', 'method', 'lastUpdated', 'endpoint', 'description',
        ];

        $response->assertOk()
            ->assertJsonStructure([
                'layers' => [
                    'rainfall' => $expectedKeys,
                    'risk' => $expectedKeys,
                    'settlement' => $expectedKeys,
                    'stations' => $expectedKeys,
                ],
            ]);

        $payload = $response->json();
        $this->assertSame('ESTIMASI_SPASIAL_IDW', $payload['layers']['rainfall']['status']);
        $this->assertSame('2025', $payload['layers']['rainfall']['period']);
        $this->assertSame('mm/tahun', $payload['layers']['rainfall']['unit']);
        $this->assertSame('API_PRIMARY', $payload['layers']['risk']['status']);
        $this->assertSame('API_PRIMARY', $payload['layers']['settlement']['status']);
        $this->assertSame('API_PRIMARY', $payload['layers']['stations']['status']);

        $this->assertSame(75, $payload['layers']['rainfall']['featureCount']);
        $this->assertSame(249, $payload['layers']['risk']['featureCount']);
        $this->assertSame(75, $payload['layers']['settlement']['featureCount']);
        $this->assertSame(9, $payload['layers']['stations']['featureCount']);

        $this->assertSame('EPSG:4326', $payload['layers']['rainfall']['crs']);
        $this->assertSame('EPSG:4326', $payload['layers']['risk']['crs']);
        $this->assertSame('EPSG:4326', $payload['layers']['settlement']['crs']);
        $this->assertSame('EPSG:4326', $payload['layers']['stations']['crs']);
    }

    public function test_individual_layer_endpoints_return_independent_geojson(): void
    {
        $resRainfall = $this->get('/api/geospatial/layers/rainfall');
        $resRainfall->assertOk();
        $this->assertStringContainsString('application/geo+json', $resRainfall->headers->get('Content-Type'));
        $rainfallJson = json_decode($resRainfall->getContent(), true);
        $this->assertSame('FeatureCollection', $rainfallJson['type']);
        $this->assertCount(75, $rainfallJson['features']);

        $resRisk = $this->get('/api/geospatial/layers/risk');
        $resRisk->assertOk();
        $this->assertStringContainsString('application/geo+json', $resRisk->headers->get('Content-Type'));
        $riskJson = json_decode($resRisk->getContent(), true);
        $this->assertSame('FeatureCollection', $riskJson['type']);
        $this->assertCount(249, $riskJson['features']);

        $resSettlement = $this->get('/api/geospatial/layers/settlement');
        $resSettlement->assertOk();
        $this->assertStringContainsString('application/geo+json', $resSettlement->headers->get('Content-Type'));
        $settlementJson = json_decode($resSettlement->getContent(), true);
        $this->assertSame('FeatureCollection', $settlementJson['type']);
        $this->assertCount(75, $settlementJson['features']);

        $resStations = $this->get('/api/geospatial/layers/stations');
        $resStations->assertOk();
        $this->assertStringContainsString('application/geo+json', $resStations->headers->get('Content-Type'));
        $stationsJson = json_decode($resStations->getContent(), true);
        $this->assertSame('FeatureCollection', $stationsJson['type']);
        $this->assertCount(9, $stationsJson['features']);
    }

    public function test_unknown_layer_returns_404(): void
    {
        $response = $this->get('/api/geospatial/layers/unknown_layer');
        $response->assertNotFound();
    }
}
