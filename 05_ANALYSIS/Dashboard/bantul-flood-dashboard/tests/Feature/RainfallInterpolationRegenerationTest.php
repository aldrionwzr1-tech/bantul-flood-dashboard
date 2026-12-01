<?php

namespace Tests\Feature;

use App\Services\RainfallDataService;
use App\Services\RainfallInterpolationService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RainfallInterpolationRegenerationTest extends TestCase
{
    public function test_interpolated_db_and_geojson_2025_are_consistent_and_within_annual_bounds(): void
    {
        $res = app(RainfallInterpolationService::class)->generateInterpolation(2025);
        $this->assertTrue($res['success']);
        $this->assertSame(2025, $res['year']);
        $this->assertSame(8, $res['station_count']);
        $this->assertSame(75, $res['kalurahan_count']);
        $this->assertSame(17, $res['kapanewon_count']);

        $dbRows = DB::table('fact_curah_hujan_interpolasi')
            ->where('tahun', 2025)
            ->get();

        $this->assertCount(92, $dbRows);

        $kalRows = $dbRows->where('tingkat_wilayah', 'KALURAHAN');
        $kapRows = $dbRows->where('tingkat_wilayah', 'KAPANEWON');
        $this->assertCount(75, $kalRows);
        $this->assertCount(17, $kapRows);

        $seenKeys = [];
        foreach ($dbRows as $row) {
            $key = $row->tingkat_wilayah.'|'.strtolower(trim((string) $row->wilayah)).'|'.$row->tahun;
            $this->assertArrayNotHasKey($key, $seenKeys, "Duplikasi terdeteksi pada {$key}");
            $seenKeys[$key] = true;

            $val = (float) $row->curah_hujan_estimasi_mm;
            $this->assertGreaterThanOrEqual(2278.70, $val);
            $this->assertLessThanOrEqual(2921.90, $val);
            $this->assertSame(8, (int) $row->jumlah_stasiun_pengamat);
            $this->assertSame('ESTIMASI_SPASIAL_TIDAK_RESMI', (string) $row->status_estimasi);
        }

        $geoPath = storage_path('app/geospatial/rainfall_kalurahan.geojson');
        $this->assertFileExists($geoPath);

        $geo = json_decode((string) file_get_contents($geoPath), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('FeatureCollection', $geo['type']);
        $this->assertCount(75, $geo['features']);

        $geoMap = [];
        foreach ($geo['features'] as $feature) {
            $this->assertIsArray($feature['geometry'] ?? null);
            $this->assertNotEmpty($feature['geometry']['coordinates'] ?? null);
            $props = $feature['properties'] ?? [];
            $this->assertSame(2025, (int) ($props['tahun'] ?? 0));
            $this->assertSame('ESTIMASI_SPASIAL_TIDAK_RESMI', (string) ($props['status_data'] ?? ''));
            $wil = strtolower(trim((string) ($props['wilayah'] ?? '')));
            $geoMap[$wil] = (float) $props['curah_hujan_mm'];
        }

        foreach ($kalRows as $kalRow) {
            $wil = strtolower(trim((string) $kalRow->wilayah));
            $this->assertArrayHasKey($wil, $geoMap);
            $this->assertEqualsWithDelta((float) $kalRow->curah_hujan_estimasi_mm, $geoMap[$wil], 0.01);
        }

        $estimates = app(RainfallDataService::class)->getAreaRainfallEstimates();
        $this->assertCount(92, $estimates);
        $this->assertSame(2025, (int) $estimates[0]['tahun']);
        $this->assertGreaterThanOrEqual(2278.70, (float) $estimates[0]['curah_hujan_estimasi_mm']);
    }
}
