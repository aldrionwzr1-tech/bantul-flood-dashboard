<?php

namespace Tests\Unit;

use App\Services\RainfallDataService;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class RainfallPeriodSeparationTest extends TestCase
{
    protected function tearDown(): void
    {
        app(RainfallDataService::class)->clearCache();
        parent::tearDown();
    }

    public function test_station_summary_separates_annual_and_monthly_and_isolates_sedayu(): void
    {
        $service = app(RainfallDataService::class);
        $stations = $service->getStationSummary(true);

        $byName = [];
        foreach ($stations as $st) {
            $byName[$st['nama_stasiun']] = $st;
        }

        $this->assertArrayHasKey('Stasiun Gedongan', $byName);
        $this->assertSame('5', $byName['Stasiun Gedongan']['jumlah_record']);
        $this->assertEqualsWithDelta(3054.60, (float) $byName['Stasiun Gedongan']['mean_mm'], 0.01);
        $this->assertSame(60, $byName['Stasiun Gedongan']['monthly_obs_count']);
        $this->assertEqualsWithDelta(254.55, (float) $byName['Stasiun Gedongan']['monthly_mean_mm'], 0.01);

        $this->assertArrayHasKey('Stasiun Dlingo', $byName);
        $this->assertSame('5', $byName['Stasiun Dlingo']['jumlah_record']);
        $this->assertEqualsWithDelta(2454.78, (float) $byName['Stasiun Dlingo']['mean_mm'], 0.01);

        // Stasiun Sedayu (1.03.0017) hanya punya 4 tahun valid (2021-2024); 2025 NULL
        $this->assertArrayHasKey('Stasiun Sedayu', $byName);
        $this->assertSame('4', $byName['Stasiun Sedayu']['jumlah_record']);
        $this->assertSame(5, $byName['Stasiun Sedayu']['jumlah_tahun_total']);
        $this->assertEqualsWithDelta(80.0, (float) $byName['Stasiun Sedayu']['kelengkapan_tahunan_pct'], 0.1);
        $this->assertSame(48, $byName['Stasiun Sedayu']['monthly_obs_count']);
    }

}
