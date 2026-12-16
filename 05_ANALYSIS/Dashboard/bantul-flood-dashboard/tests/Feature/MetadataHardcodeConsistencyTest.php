<?php

namespace Tests\Feature;

use App\Models\FactCurahHujanInterpolasi;
use App\Services\RainfallDataService;
use Tests\TestCase;

/**
 * Regresi Tahap 5.3B4: metadata aktual menggantikan narasi hardcode.
 */
class MetadataHardcodeConsistencyTest extends TestCase
{
    protected function tearDown(): void
    {
        app(RainfallDataService::class)->clearCache();
        parent::tearDown();
    }

    public function test_settlement_layer_metadata_reports_latest_year_coverage(): void
    {
        $res = $this->getJson('/api/geospatial/layers');
        $res->assertStatus(200);

        $coverage = $res->json('layers.settlement.yearCoverage');
        $this->assertIsArray($coverage);
        $this->assertSame(2024, (int) $coverage['year']);
        $this->assertSame(17, (int) $coverage['total']);
        $this->assertSame(13, (int) $coverage['covered']);
        $this->assertSame('PARTIAL', $res->json('layers.settlement.yearStatus'));
        $this->assertStringContainsString('13/17', (string) $res->json('layers.settlement.description'));
    }

    public function test_rainfall_layer_metadata_exposes_actual_idw_station_count(): void
    {
        $res = $this->getJson('/api/geospatial/layers');
        $res->assertStatus(200);

        $idwYear = (int) $res->json('layers.rainfall.period');
        $expectedStations = (int) FactCurahHujanInterpolasi::query()
            ->where('tahun', $idwYear)
            ->max('jumlah_stasiun_pengamat');

        $this->assertGreaterThan(0, $expectedStations);
        $this->assertSame($expectedStations, (int) $res->json('layers.rainfall.stationCount'));
        $this->assertSame('FULL', $res->json('layers.rainfall.yearStatus'));
    }

    public function test_annual_summary_json_fallback_carries_full_partial_metadata(): void
    {
        $service = app(RainfallDataService::class);
        $method = new \ReflectionMethod($service, 'normalizeAnnualSummaryFallback');
        $method->setAccessible(true);

        $rows = $method->invoke($service, [
            ['tahun' => '2021', 'mean_mm' => '100', 'jumlah_stasiun' => '22'],
            ['tahun' => '2022', 'mean_mm' => '150', 'year_status' => 'FULL', 'months_covered' => 12, 'annual_stations' => 22],
            ['tahun' => '2026', 'mean_mm' => '500', 'jumlah_stasiun' => '1'],
            ['tahun' => '2025', 'mean_mm' => '200', 'year_status' => 'partial', 'annual_stations' => '5'],
        ]);

        $byYear = collect($rows)->keyBy('tahun');

        // Data fallback lama tanpa metadata kelengkapan tidak otomatis FULL.
        $this->assertSame('PARTIAL', $byYear['2021']['year_status']);
        // Status eksplisit dengan bukti cakupan tetap dihormati.
        $this->assertSame('FULL', $byYear['2022']['year_status']);
        // Record tunggal tidak otomatis dianggap setahun penuh.
        $this->assertSame('PARTIAL', $byYear['2026']['year_status']);
        // Status eksplisit (termasuk huruf kecil) dinormalisasi.
        $this->assertSame('PARTIAL', $byYear['2025']['year_status']);

        foreach ($rows as $row) {
            $this->assertArrayHasKey('completeness_pct', $row);
            $this->assertArrayHasKey('expected_stations', $row);
            $this->assertArrayHasKey('months_covered', $row);
        }
    }
}
