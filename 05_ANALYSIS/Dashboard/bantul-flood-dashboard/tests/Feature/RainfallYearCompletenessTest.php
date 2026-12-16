<?php

namespace Tests\Feature;

use App\Models\FactCurahHujan;
use App\Services\RainfallDataService;
use Tests\TestCase;

/**
 * Regresi Tahap 5.3B3: klasifikasi tahun penuh/parsial pada statistik curah hujan.
 *
 * Tahun tidak dianggap penuh hanya karena memiliki record tahunan. Kelengkapan
 * dihitung dari cakupan periode (12 bulan) dan cakupan stasiun terhadap kontrak
 * indikator aktual.
 */
class RainfallYearCompletenessTest extends TestCase
{
    protected function tearDown(): void
    {
        app(RainfallDataService::class)->clearCache();
        parent::tearDown();
    }

    private function service(): RainfallDataService
    {
        return app(RainfallDataService::class);
    }

    private function addAnnual(int $tahun, string $idData, ?float $mm, string $status = 'tetap'): void
    {
        FactCurahHujan::create([
            'id_data' => $idData,
            'nama_indikator' => "Curah Hujan Tahunan {$idData}",
            'jenis_periode' => 'TAHUNAN',
            'tahun' => $tahun,
            'bulan' => 0,
            'curah_hujan_mm' => $mm,
            'value_raw' => $mm === null ? 'n/a' : (string) $mm,
            'status_data' => $status,
        ]);
    }

    private function addMonthly(int $tahun, string $baseId, int $bulan, ?float $mm): void
    {
        FactCurahHujan::create([
            'id_data' => $baseId.'.'.str_pad((string) $bulan, 3, '0', STR_PAD_LEFT),
            'nama_indikator' => "Curah Hujan Bulanan {$baseId} Bulan {$bulan}",
            'jenis_periode' => 'BULANAN',
            'tahun' => $tahun,
            'bulan' => $bulan,
            'curah_hujan_mm' => $mm,
            'value_raw' => $mm === null ? 'n/a' : (string) $mm,
            'status_data' => $mm === null ? 'tidakada' : 'tetap',
        ]);
    }

    /**
     * @return array<int, string>
     */
    private function baseIndicatorIds(): array
    {
        return FactCurahHujan::query()
            ->where('jenis_periode', 'TAHUNAN')
            ->distinct()
            ->pluck('id_data')
            ->map(fn (string $id): string => implode('.', array_slice(explode('.', $id), 0, 3)))
            ->unique()
            ->values()
            ->all();
    }

    public function test_2025_is_partial_until_missing_indicator_is_available(): void
    {
        $row = collect($this->service()->getAnnualSummary(true))->firstWhere('tahun', '2025');

        $this->assertNotNull($row);
        $this->assertSame('12', (string) $row['months_covered']);
        $this->assertSame('PARTIAL', $row['year_status']);
        $this->assertLessThan((int) $row['expected_stations'], (int) $row['annual_stations']);

        // Lengkapi indikator 2025 yang berstatus tidakada → tahun menjadi FULL.
        $missingRows = FactCurahHujan::query()
            ->where('tahun', 2025)
            ->where('bulan', 0)
            ->where('jenis_periode', 'TAHUNAN')
            ->get()
            ->filter(fn (FactCurahHujan $r): bool => $r->curah_hujan_mm === null
                || strtolower((string) $r->status_data) === 'tidakada');
        $this->assertNotEmpty($missingRows);
        foreach ($missingRows as $missing) {
            $missing->update(['curah_hujan_mm' => 2100.0, 'status_data' => 'tetap']);
        }

        $this->service()->clearCache();
        $row = collect($this->service()->getAnnualSummary(true))->firstWhere('tahun', '2025');
        $this->assertSame('FULL', $row['year_status']);
    }

    public function test_partial_2026_with_one_station_is_classified_partial(): void
    {
        $this->addAnnual(2026, '1.03.0008', 1200.0);
        $this->addMonthly(2026, '1.03.0008', 1, 100.0);
        $this->addMonthly(2026, '1.03.0008', 2, 110.0);
        $this->addMonthly(2026, '1.03.0008', 3, 120.0);

        $row = collect($this->service()->getAnnualSummary(true))->firstWhere('tahun', '2026');

        $this->assertNotNull($row);
        $this->assertSame('PARTIAL', $row['year_status']);
        $this->assertSame('3', (string) $row['months_covered']);
        $this->assertSame('1', (string) $row['annual_stations']);
    }

    public function test_2026_without_records_has_no_annual_row(): void
    {
        $this->assertNull(collect($this->service()->getAnnualSummary(true))->firstWhere('tahun', '2026'));
    }

    public function test_partial_2026_is_not_annual_peak(): void
    {
        $this->addAnnual(2026, '1.03.0008', 9999.0);
        $this->addMonthly(2026, '1.03.0008', 1, 100.0);

        $insights = $this->service()->getInsightsMatrix();

        $this->assertStringNotContainsString('2026', $insights[0]['fakta']);
        $this->assertStringNotContainsString('9999', $insights[0]['fakta']);
    }

    public function test_full_2026_can_be_annual_peak(): void
    {
        $baseIds = $this->baseIndicatorIds();
        $this->assertCount(22, $baseIds, 'Kontrak data aktual: 22 indikator curah hujan.');

        foreach ($baseIds as $id) {
            $this->addAnnual(2026, $id, 6000.0);
        }
        for ($m = 1; $m <= 12; $m++) {
            $this->addMonthly(2026, $baseIds[0], $m, 100.0);
        }

        $row = collect($this->service()->getAnnualSummary(true))->firstWhere('tahun', '2026');
        $this->assertSame('FULL', $row['year_status']);

        $insights = $this->service()->getInsightsMatrix();
        $this->assertStringContainsString('2026', $insights[0]['fakta']);
    }

    public function test_null_values_are_not_counted_as_zero_or_coverage(): void
    {
        $this->addAnnual(2026, '1.03.0008', 1000.0);
        $this->addAnnual(2026, '1.03.0009', null);
        $this->addAnnual(2026, '1.03.0010', 0.0);
        $this->addMonthly(2026, '1.03.0008', 1, null);
        $this->addMonthly(2026, '1.03.0008', 2, 0.0);

        $row = collect($this->service()->getAnnualSummary(true))->firstWhere('tahun', '2026');

        $this->assertNotNull($row);
        // 1000 (valid) dan 0 (valid) dihitung; NULL tidak dihitung sebagai nol.
        $this->assertSame('2', (string) $row['jumlah_record']);
        $this->assertEqualsWithDelta(500.0, (float) $row['mean_mm'], 0.001);
        // Bulan 1 NULL tidak menambah cakupan; bulan 2 bernilai nol valid tetap dihitung.
        $this->assertSame('1', (string) $row['months_covered']);
        $this->assertSame('2', (string) $row['annual_stations']);
        $this->assertSame('2', (string) $row['stations_covered']);
    }

    public function test_summary_analytics_and_api_metadata_are_consistent(): void
    {
        $this->addAnnual(2026, '1.03.0008', 1500.0);
        $this->addMonthly(2026, '1.03.0008', 1, 100.0);

        $summary = collect($this->service()->getAnnualSummary(true))->firstWhere('tahun', '2026');
        $analytics = collect($this->service()->getAnnualAnalytics(true))->firstWhere('tahun', '2026');

        $this->assertNotNull($summary);
        $this->assertNotNull($analytics);
        foreach (['year_status', 'completeness_pct', 'months_covered', 'annual_stations', 'expected_stations'] as $field) {
            $this->assertSame((string) $summary[$field], (string) $analytics[$field], "Field {$field} harus konsisten summary → analytics.");
        }

        $this->service()->clearCache();
        $res = $this->getJson('/api/dashboard');
        $res->assertStatus(200);

        $apiRow = collect($res->json('analytics.annual'))->firstWhere('tahun', '2026');
        $this->assertNotNull($apiRow);
        $this->assertSame('PARTIAL', $apiRow['year_status']);
        $this->assertSame((string) $summary['completeness_pct'], (string) $apiRow['completeness_pct']);
    }
}
