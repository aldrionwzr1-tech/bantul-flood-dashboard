<?php

namespace Tests\Feature;

use App\Services\RainfallDataService;
use Tests\TestCase;

/**
 * Migrasi 2H.9D/2H.10G3: jalur baca dan layer IDW sudah dihapus.
 * Test ini menjaga agar IDW tidak diekspos kembali oleh API/dashboard.
 */
class IdwGeojsonConsistencyTest extends TestCase
{
    public function test_idw_read_methods_are_removed_from_service(): void
    {
        $service = app(RainfallDataService::class);

        $this->assertFalse(method_exists($service, 'getAreaRainfallEstimates'));
        $this->assertFalse(method_exists($service, 'getRainfallLayerFileInfo'));
        $this->assertFalse(method_exists($service, 'getRainfallLayerGeoJsonString'));
    }

    public function test_dashboard_does_not_expose_idw_layer(): void
    {
        $res = $this->getJson('/api/geospatial/layers')->assertStatus(200);
        $this->assertNull($res->json('layers.rainfall'));

        $this->get('/api/geospatial/layers/rainfall')->assertStatus(404);
    }
}
