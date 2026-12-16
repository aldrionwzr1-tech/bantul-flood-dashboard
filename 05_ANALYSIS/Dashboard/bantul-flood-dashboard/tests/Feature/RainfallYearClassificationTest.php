<?php

namespace Tests\Feature;

use App\Models\FactCurahHujan;
use App\Services\RainfallDataService;
use Tests\TestCase;

/**
 * Regresi Tahap 5.3B5C: kontrak klasifikasi tahun FULL/PARTIAL dan fallback JSON.
 */
class RainfallYearClassificationTest extends TestCase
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

    public function test_full_year_requires_12_months_and_all_indicators(): void
    {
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
        $this->assertSame('12', (string) $row['months_covered']);
        $this->assertSame((string) $row['expected_stations'], (string) $row['annual_stations']);
    }

    public function test_three_stations_without_full_coverage_is_partial(): void
    {
        foreach (['1.03.0008', '1.03.0009', '1.03.0010'] as $id) {
            $this->addAnnual(2026, $id, 500.0);
            for ($m = 1; $m <= 3; $m++) {
                $this->addMonthly(2026, $id, $m, 50.0);
            }
        }

        $row = collect($this->service()->getAnnualSummary(true))->firstWhere('tahun', '2026');

        $this->assertNotNull($row);
        $this->assertSame('PARTIAL', $row['year_status'], 'Tiga stasiun saja bukan tahun penuh.');
        $this->assertSame('3', (string) $row['months_covered']);
        $this->assertSame('3', (string) $row['annual_stations']);
    }

    public function test_annual_only_year_without_coverage_metadata_is_conservative(): void
    {
        $baseIds = FactCurahHujan::query()
            ->where('jenis_periode', 'TAHUNAN')
            ->distinct()
            ->pluck('id_data')
            ->map(fn (string $id): string => implode('.', array_slice(explode('.', $id), 0, 3)))
            ->unique()
            ->values();

        foreach ($baseIds as $id) {
            $this->addAnnual(2027, $id, 100.0);
        }

        $row = collect($this->service()->getAnnualSummary(true))->firstWhere('tahun', '2027');

        $this->assertNotNull($row);
        $this->assertSame('0', (string) $row['months_covered']);
        $this->assertSame('PARTIAL', $row['year_status'], 'Tanpa bukti 12 bulan, status tidak boleh FULL.');
    }

    public function test_null_is_not_zero_and_valid_zero_counts(): void
    {
        $this->addAnnual(2026, '1.03.0008', 1000.0);
        $this->addAnnual(2026, '1.03.0009', null);
        $this->addAnnual(2026, '1.03.0010', 0.0);
        $this->addMonthly(2026, '1.03.0008', 1, null);
        $this->addMonthly(2026, '1.03.0008', 2, 0.0);

        $row = collect($this->service()->getAnnualSummary(true))->firstWhere('tahun', '2026');

        $this->assertNotNull($row);
        $this->assertSame('2', (string) $row['jumlah_record'], 'NULL tidak dihitung; nol valid dihitung.');
        $this->assertSame('1', (string) $row['months_covered'], 'Bulan NULL tidak menambah cakupan.');
        $this->assertSame('2', (string) $row['annual_stations']);
        $this->assertEqualsWithDelta(500.0, (float) $row['mean_mm'], 0.001);
        $this->assertSame('PARTIAL', $row['year_status']);
    }

    public function test_fallback_summary_without_metadata_is_partial_and_explicit_status_is_kept(): void
    {
        $service = $this->service();
        $method = new \ReflectionMethod($service, 'normalizeAnnualSummaryFallback');
        $method->setAccessible(true);

        $rows = $method->invoke($service, [
            ['tahun' => '2020', 'mean_mm' => '1', 'jumlah_stasiun' => '22'],
            ['tahun' => '2021', 'mean_mm' => '2', 'year_status' => 'FULL', 'months_covered' => 12, 'annual_stations' => 22],
            ['tahun' => '2022', 'mean_mm' => '3', 'year_status' => 'partial'],
        ]);

        $byYear = collect($rows)->keyBy('tahun');
        $this->assertSame('PARTIAL', $byYear['2020']['year_status'], 'Data lama tanpa metadata tidak otomatis FULL.');
        $this->assertSame('FULL', $byYear['2021']['year_status']);
        $this->assertSame('PARTIAL', $byYear['2022']['year_status']);
    }

    public function test_fallback_analytics_without_metadata_defaults_to_partial(): void
    {
        $service = $this->service();
        $method = new \ReflectionMethod($service, 'normalizeAnnualAnalyticsFallback');
        $method->setAccessible(true);

        $rows = $method->invoke($service, [
            ['tahun' => '2020', 'rata_rata_mm' => '1'],
            ['tahun' => '2021', 'rata_rata_mm' => '2', 'year_status' => 'FULL'],
        ]);

        $byYear = collect($rows)->keyBy('tahun');
        $this->assertSame('PARTIAL', $byYear['2020']['year_status']);
        $this->assertSame('FULL', $byYear['2021']['year_status']);
        $this->assertArrayHasKey('completeness_pct', $byYear['2020']);
    }

    public function test_api_annual_metadata_matches_summary(): void
    {
        $this->service()->clearCache();
        $summary = collect($this->service()->getAnnualSummary(true))->keyBy('tahun');

        $res = $this->getJson('/api/dashboard');
        $res->assertStatus(200);

        $annual = $res->json('analytics.annual');
        $this->assertNotEmpty($annual);
        foreach ($annual as $row) {
            $this->assertArrayHasKey($row['tahun'], $summary->all());
            $this->assertSame($summary[$row['tahun']]['year_status'], $row['year_status']);
        }

        // Perbandingan antar-tahun hanya untuk pasangan FULL–FULL.
        $rows = collect($annual);
        foreach ($annual as $row) {
            if (! $row['perubahan_comparable']) {
                $this->assertSame('', (string) $row['perubahan_vs_tahun_sebelumnya_pct']);
                $this->assertNotSame('', (string) $row['perubahan_note']);
            } else {
                $this->assertSame('FULL', $row['year_status']);
            }
        }

        // 2024 satu-satunya tahun FULL pada dataset aktual; pembanding 2023 parsial.
        $row2024 = $rows->firstWhere('tahun', '2024');
        $this->assertNotNull($row2024);
        $this->assertSame('FULL', $row2024['year_status']);
        $this->assertFalse($row2024['perubahan_comparable']);
        $this->assertStringContainsString('pembanding', strtolower((string) $row2024['perubahan_note']));
    }
}
