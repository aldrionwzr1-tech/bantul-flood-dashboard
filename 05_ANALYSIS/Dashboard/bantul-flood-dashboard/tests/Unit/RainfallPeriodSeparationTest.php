<?php

namespace Tests\Unit;

use App\Services\RainfallDataService;
use App\Services\RainfallInterpolationService;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class RainfallPeriodSeparationTest extends TestCase
{
    protected function tearDown(): void
    {
        app(RainfallDataService::class)->clearCache();
        parent::tearDown();
    }

    public function test_interpolation_2025_uses_annual_values_only_for_gedongan_and_dlingo(): void
    {
        $dataService = app(RainfallDataService::class);
        $interpService = app(RainfallInterpolationService::class);

        $records = $dataService->getRainfallRecords(true);
        $coords = [
            'Stasiun Gedongan' => ['lng' => 110.26761, 'lat' => -7.95394],
            'Stasiun Dlingo' => ['lng' => 110.46414, 'lat' => -7.88782],
            'Stasiun Sedayu' => ['lng' => 110.24920, 'lat' => -7.84721],
        ];

        $resolved = $interpService->resolveAnnualStationValues($records, 2025, $coords);

        $this->assertArrayHasKey('Stasiun Gedongan', $resolved);
        $this->assertEqualsWithDelta(2489.00, $resolved['Stasiun Gedongan']['curah_hujan_mm'], 0.01);
        $this->assertSame('TAHUNAN', $resolved['Stasiun Gedongan']['period_source']);

        $this->assertArrayHasKey('Stasiun Dlingo', $resolved);
        $this->assertEqualsWithDelta(2921.90, $resolved['Stasiun Dlingo']['curah_hujan_mm'], 0.01);
        $this->assertSame('TAHUNAN', $resolved['Stasiun Dlingo']['period_source']);

        // Sedayu 1.03.0017 tahun 2025 adalah NULL/tidakada; tidak boleh tercampur dengan BPP Sedayu (9.29.0008)
        $this->assertArrayNotHasKey('Stasiun Sedayu', $resolved);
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

    public function test_monthly_fallback_requires_all_12_valid_months_and_preserves_zero(): void
    {
        $interpService = app(RainfallInterpolationService::class);
        $coords = [
            'Stasiun Gedongan' => ['lng' => 110.26761, 'lat' => -7.95394],
            'Stasiun Dlingo' => ['lng' => 110.46414, 'lat' => -7.88782],
        ];

        $records = [
            // Gedongan: tidak ada TAHUNAN, tapi ada 12 BULANAN valid (termasuk 0.0 eksplisit di bulan kemarau)
            ['nama_stasiun' => 'Gedongan', 'tahun' => 2025, 'bulan' => 1, 'jenis_periode' => 'BULANAN', 'curah_hujan_mm' => 300.0, 'status_data' => 'tetap'],
            ['nama_stasiun' => 'Gedongan', 'tahun' => 2025, 'bulan' => 2, 'jenis_periode' => 'BULANAN', 'curah_hujan_mm' => 250.0, 'status_data' => 'tetap'],
            ['nama_stasiun' => 'Gedongan', 'tahun' => 2025, 'bulan' => 3, 'jenis_periode' => 'BULANAN', 'curah_hujan_mm' => 200.0, 'status_data' => 'tetap'],
            ['nama_stasiun' => 'Gedongan', 'tahun' => 2025, 'bulan' => 4, 'jenis_periode' => 'BULANAN', 'curah_hujan_mm' => 150.0, 'status_data' => 'tetap'],
            ['nama_stasiun' => 'Gedongan', 'tahun' => 2025, 'bulan' => 5, 'jenis_periode' => 'BULANAN', 'curah_hujan_mm' => 100.0, 'status_data' => 'tetap'],
            ['nama_stasiun' => 'Gedongan', 'tahun' => 2025, 'bulan' => 6, 'jenis_periode' => 'BULANAN', 'curah_hujan_mm' => 50.0, 'status_data' => 'tetap'],
            ['nama_stasiun' => 'Gedongan', 'tahun' => 2025, 'bulan' => 7, 'jenis_periode' => 'BULANAN', 'curah_hujan_mm' => 0.0, 'status_data' => 'tetap'],
            ['nama_stasiun' => 'Gedongan', 'tahun' => 2025, 'bulan' => 8, 'jenis_periode' => 'BULANAN', 'curah_hujan_mm' => 0.0, 'status_data' => 'tetap'],
            ['nama_stasiun' => 'Gedongan', 'tahun' => 2025, 'bulan' => 9, 'jenis_periode' => 'BULANAN', 'curah_hujan_mm' => 50.0, 'status_data' => 'tetap'],
            ['nama_stasiun' => 'Gedongan', 'tahun' => 2025, 'bulan' => 10, 'jenis_periode' => 'BULANAN', 'curah_hujan_mm' => 150.0, 'status_data' => 'tetap'],
            ['nama_stasiun' => 'Gedongan', 'tahun' => 2025, 'bulan' => 11, 'jenis_periode' => 'BULANAN', 'curah_hujan_mm' => 250.0, 'status_data' => 'tetap'],
            ['nama_stasiun' => 'Gedongan', 'tahun' => 2025, 'bulan' => 12, 'jenis_periode' => 'BULANAN', 'curah_hujan_mm' => 300.0, 'status_data' => 'tetap'],

            // Dlingo: tidak ada TAHUNAN, hanya 11 bulan valid (1 bulan tidakada/NULL) -> ditolak
            ['nama_stasiun' => 'Dlingo', 'tahun' => 2025, 'bulan' => 1, 'jenis_periode' => 'BULANAN', 'curah_hujan_mm' => 300.0, 'status_data' => 'tetap'],
            ['nama_stasiun' => 'Dlingo', 'tahun' => 2025, 'bulan' => 2, 'jenis_periode' => 'BULANAN', 'curah_hujan_mm' => 250.0, 'status_data' => 'tetap'],
            ['nama_stasiun' => 'Dlingo', 'tahun' => 2025, 'bulan' => 3, 'jenis_periode' => 'BULANAN', 'curah_hujan_mm' => 200.0, 'status_data' => 'tetap'],
            ['nama_stasiun' => 'Dlingo', 'tahun' => 2025, 'bulan' => 4, 'jenis_periode' => 'BULANAN', 'curah_hujan_mm' => 150.0, 'status_data' => 'tetap'],
            ['nama_stasiun' => 'Dlingo', 'tahun' => 2025, 'bulan' => 5, 'jenis_periode' => 'BULANAN', 'curah_hujan_mm' => 100.0, 'status_data' => 'tetap'],
            ['nama_stasiun' => 'Dlingo', 'tahun' => 2025, 'bulan' => 6, 'jenis_periode' => 'BULANAN', 'curah_hujan_mm' => 50.0, 'status_data' => 'tetap'],
            ['nama_stasiun' => 'Dlingo', 'tahun' => 2025, 'bulan' => 7, 'jenis_periode' => 'BULANAN', 'curah_hujan_mm' => null, 'status_data' => 'tidakada'],
            ['nama_stasiun' => 'Dlingo', 'tahun' => 2025, 'bulan' => 8, 'jenis_periode' => 'BULANAN', 'curah_hujan_mm' => 0.0, 'status_data' => 'tetap'],
            ['nama_stasiun' => 'Dlingo', 'tahun' => 2025, 'bulan' => 9, 'jenis_periode' => 'BULANAN', 'curah_hujan_mm' => 50.0, 'status_data' => 'tetap'],
            ['nama_stasiun' => 'Dlingo', 'tahun' => 2025, 'bulan' => 10, 'jenis_periode' => 'BULANAN', 'curah_hujan_mm' => 150.0, 'status_data' => 'tetap'],
            ['nama_stasiun' => 'Dlingo', 'tahun' => 2025, 'bulan' => 11, 'jenis_periode' => 'BULANAN', 'curah_hujan_mm' => 250.0, 'status_data' => 'tetap'],
            ['nama_stasiun' => 'Dlingo', 'tahun' => 2025, 'bulan' => 12, 'jenis_periode' => 'BULANAN', 'curah_hujan_mm' => 300.0, 'status_data' => 'tetap'],
        ];

        $resolved = $interpService->resolveAnnualStationValues($records, 2025, $coords);

        $this->assertArrayHasKey('Stasiun Gedongan', $resolved);
        $this->assertSame('BULANAN_12_BULAN_FALLBACK', $resolved['Stasiun Gedongan']['period_source']);
        $this->assertEqualsWithDelta(1800.0, $resolved['Stasiun Gedongan']['curah_hujan_mm'], 0.01);

        $this->assertArrayNotHasKey('Stasiun Dlingo', $resolved);
    }
}
