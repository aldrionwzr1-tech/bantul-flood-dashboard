<?php

namespace Tests\Feature;

use App\Models\FactCurahHujan;
use App\Services\RainfallDataService;
use Tests\TestCase;

/**
 * Regresi Tahap 5.3B2: kontrak API untuk empty-state tahun curah hujan.
 *
 * Tahun tanpa record tidak boleh menghasilkan baris agregat (agar frontend
 * menampilkan empty-state, bukan angka dari tahun lain). Tahun parsial hanya
 * diagregasi dari record tahun itu sendiri.
 */
class RainfallYearEmptyStateTest extends TestCase
{
    protected function tearDown(): void
    {
        app(RainfallDataService::class)->clearCache();
        parent::tearDown();
    }

    public function test_year_without_records_has_no_annual_row_or_analytics(): void
    {
        $service = app(RainfallDataService::class);

        $annual = collect($service->getAnnualSummary(true));
        $this->assertNull($annual->firstWhere('tahun', '2027'));
        $this->assertNull($annual->firstWhere('tahun', '2026'));

        $analytics = collect($service->getAnnualAnalytics(true));
        $this->assertNull($analytics->firstWhere('tahun', '2027'));
    }

    public function test_partial_2026_records_only_aggregate_2026_values(): void
    {
        FactCurahHujan::create([
            'id_data' => '1.03.0015',
            'nama_indikator' => 'Curah Hujan Tahunan Gedongan',
            'jenis_periode' => 'TAHUNAN',
            'tahun' => 2026,
            'bulan' => 0,
            'curah_hujan_mm' => 3000.00,
            'value_raw' => '3.000,00',
            'status_data' => 'sementara',
        ]);
        FactCurahHujan::create([
            'id_data' => '1.03.0009',
            'nama_indikator' => 'Curah Hujan Tahunan Nyemengan',
            'jenis_periode' => 'TAHUNAN',
            'tahun' => 2026,
            'bulan' => 0,
            'curah_hujan_mm' => 4000.00,
            'value_raw' => '4.000,00',
            'status_data' => 'sementara',
        ]);

        $service = app(RainfallDataService::class);
        $annual = collect($service->getAnnualSummary(true));

        $row2026 = $annual->firstWhere('tahun', '2026');
        $this->assertNotNull($row2026, 'Baris 2026 harus terbentuk dari record 2026.');
        $this->assertSame('2', (string) $row2026['jumlah_record']);
        $this->assertEqualsWithDelta(3500.0, (float) $row2026['mean_mm'], 0.001);

        // Nilai 2026 tidak boleh tercampur dengan agregat tahun lain.
        $row2025 = $annual->firstWhere('tahun', '2025');
        $this->assertNotNull($row2025);
        $this->assertNotEquals((float) $row2025['mean_mm'], (float) $row2026['mean_mm']);

        // Analitik tahunan juga memisahkan 2026 dari tahun sebelumnya.
        $analytics2026 = collect($service->getAnnualAnalytics(true))->firstWhere('tahun', '2026');
        $this->assertNotNull($analytics2026);
        $this->assertEqualsWithDelta(3500.0, (float) $analytics2026['rata_rata_mm'], 0.001);
    }
}
