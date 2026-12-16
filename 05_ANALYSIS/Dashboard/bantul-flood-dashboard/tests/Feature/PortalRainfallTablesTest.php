<?php

namespace Tests\Feature;

use App\Models\PortalRainfallFetch;
use App\Models\PortalRainfallValue;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Regresi Tahap P14C: skema dan relasi tabel portal rainfall.
 */
class PortalRainfallTablesTest extends TestCase
{
    private function makeFetch(array $overrides = []): PortalRainfallFetch
    {
        return PortalRainfallFetch::create(array_merge([
            'id_data' => '1.03.0013',
            'instansi_code' => '10300',
            'source_url' => 'https://data.bantulkab.go.id/search/detail?data_id=1.03.0013',
            'html_sha256' => str_repeat('a', 64),
            'http_status' => 200,
            'byte_length' => 1234,
            'fetched_at' => now(),
            'parser_version' => 'v1',
            'structure_status' => 'VALID',
            'calibration_status' => 'PASS',
            'calibration_detail' => ['matched' => 24, 'total' => 24],
        ], $overrides));
    }

    private function makeValue(PortalRainfallFetch $fetch, array $overrides = []): PortalRainfallValue
    {
        return $fetch->values()->create(array_merge([
            'id_data' => '1.03.0013',
            'data_id_detail' => '1.03.0013.001',
            'tahun' => 2026,
            'bulan' => 1,
            'nilai' => 445.9,
            'status_raw' => 'Tetap',
            'status_normalized' => 'tetap',
            'is_missing' => false,
            'is_zero' => false,
            'period_type' => 'BULANAN',
        ], $overrides));
    }

    public function test_tables_exist_and_relations_work(): void
    {
        $this->assertTrue(Schema::hasTable('portal_rainfall_fetches'));
        $this->assertTrue(Schema::hasTable('portal_rainfall_values'));

        $fetch = $this->makeFetch();
        $value = $this->makeValue($fetch);
        $this->makeValue($fetch, [
            'data_id_detail' => '1.03.0013.011',
            'bulan' => 11,
            'nilai' => null,
            'status_raw' => null,
            'status_normalized' => null,
            'is_missing' => true,
        ]);

        $this->assertCount(2, $fetch->fresh()->values);
        $this->assertSame(2026, $value->tahun);
        $this->assertSame(1, $value->bulan);
        $this->assertEqualsWithDelta(445.9, (float) $value->nilai, 0.0001);
        $this->assertFalse($value->is_missing);
        $this->assertSame($fetch->id, $value->fetch->id);
        $this->assertIsArray($fetch->fresh()->calibration_detail);

        $missing = $fetch->values()->where('bulan', 11)->first();
        $this->assertTrue($missing->is_missing);
        $this->assertNull($missing->nilai);
    }

    public function test_duplicate_fetch_is_rejected(): void
    {
        $this->makeFetch();

        $this->expectException(QueryException::class);
        $this->makeFetch();
    }

    public function test_duplicate_value_is_rejected(): void
    {
        $fetch = $this->makeFetch();
        $this->makeValue($fetch);

        $this->expectException(QueryException::class);
        $this->makeValue($fetch);
    }

    public function test_values_cascade_when_fetch_is_deleted(): void
    {
        $fetch = $this->makeFetch();
        $this->makeValue($fetch);
        $this->assertSame(1, PortalRainfallValue::count());

        $fetch->delete();

        $this->assertSame(0, PortalRainfallValue::count());
    }
}
