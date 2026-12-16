<?php

namespace Tests\Feature;

use App\Models\FactCurahHujan;
use App\Services\FloodRiskService;
use App\Services\RainfallDataService;
use App\Services\RainfallStationService;
use App\Services\VulnerableSettlementService;
use Tests\TestCase;

class DashboardFilterAuditTest extends TestCase
{
    protected function tearDown(): void
    {
        app(RainfallDataService::class)->clearCache();
        parent::tearDown();
    }

    private function createRainfallRow(string $idData, int $tahun, int $bulan, string $periode, ?float $mm): void
    {
        FactCurahHujan::create([
            'id_data' => $idData,
            'nama_indikator' => "Indikator {$idData}",
            'jenis_periode' => $periode,
            'tahun' => $tahun,
            'bulan' => $bulan,
            'curah_hujan_mm' => $mm,
            'value_raw' => $mm === null ? 'n/a' : (string) $mm,
            'status_data' => $mm === null ? 'tidakada' : 'tetap',
        ]);
    }

    /**
     * Kesiapan 2026: tahun 2026 tidak dilarang; setiap baris tahunan wajib memiliki
     * metadata kelengkapan eksplisit dan tahun baru tidak otomatis dianggap penuh.
     */
    public function test_year_coverage_metadata_and_2026_readiness(): void
    {
        $rainfallService = app(RainfallDataService::class);
        $annual = $rainfallService->getAnnualSummary(true);
        $years = array_map(static fn (array $row): string => (string) $row['tahun'], $annual);

        foreach (['2021', '2022', '2023', '2024', '2025'] as $expectedYear) {
            $this->assertContains($expectedYear, $years);
        }

        foreach ($annual as $row) {
            $this->assertContains($row['year_status'], ['FULL', 'PARTIAL']);
            $this->assertArrayHasKey('months_covered', $row);
            $this->assertArrayHasKey('stations_covered', $row);
            $this->assertArrayHasKey('annual_stations', $row);
            $this->assertArrayHasKey('expected_stations', $row);
        }

        $row2025 = collect($annual)->firstWhere('tahun', '2025');
        $this->assertSame('12', (string) $row2025['months_covered']);
        $this->assertSame('PARTIAL', $row2025['year_status'], 'Satu indikator 2025 berstatus tidakada sehingga belum FULL.');

        // 2026 tidak dilarang: bila belum ada, tidak boleh ada baris fiktif.
        $this->assertNull(collect($annual)->firstWhere('tahun', '2026'));

        // Simulasi satu record 2026: harus dikenali sebagai PARTIAL, bukan setahun penuh.
        $this->createRainfallRow('1.03.0008', 2026, 0, 'TAHUNAN', 4500.50);
        $rainfallService->clearCache();

        $row2026 = collect($rainfallService->getAnnualSummary(true))->firstWhere('tahun', '2026');
        $this->assertNotNull($row2026, 'Tahun 2026 harus muncul saat record tersedia.');
        $this->assertSame('PARTIAL', $row2026['year_status']);
        $this->assertLessThan(100, (float) $row2026['completeness_pct']);
    }

    /**
     * Memastikan data permukiman 2024 merefleksikan kondisi aktual (hanya 13 dari 17 Kapanewon) dan data kosong tidak diisi nol.
     */
    public function test_settlement_2024_completeness_and_zero_fallback_avoidance(): void
    {
        $settlementService = app(VulnerableSettlementService::class);
        $completeness = $settlementService->getSettlementCompleteness();

        $comp2024 = null;
        foreach ($completeness as $c) {
            if ($c['tahun'] === '2024' || (int) $c['tahun'] === 2024) {
                $comp2024 = $c;
                break;
            }
        }

        $this->assertNotNull($comp2024, 'Kelengkapan tahun 2024 harus terdefinisi');
        $this->assertSame('13', (string) $comp2024['nilai_valid'], 'Tepat 13 Kapanewon harus valid di 2024');
        $this->assertSame('4', (string) $comp2024['nilai_missing'], 'Tepat 4 Kapanewon harus missing di 2024');

        $kapLong = $settlementService->getKapanewonLong();
        $missing2024 = array_filter(
            $kapLong,
            static fn (array $r): bool => $r['tahun'] === '2024' && $r['luas_permukiman_raw'] === ''
        );
        $this->assertCount(4, $missing2024, 'Empat Kapanewon yang belum lengkap tidak boleh otomatis diisi nol');

        $missingNames = array_map(static fn (array $r): string => $r['wilayah'], $missing2024);
        sort($missingNames);
        $this->assertSame(['Dlingo', 'Piyungan', 'Pleret', 'Sedayu'], array_values($missingNames));
    }

    /**
     * Memastikan dataset risiko adalah 249 poligon zona risiko statis tanpa atribut waktu tahunan.
     */
    public function test_flood_risk_dataset_is_static_and_not_temporal(): void
    {
        $riskService = app(FloodRiskService::class);
        $records = $riskService->getRiskRecords();

        $this->assertCount(249, $records);
        foreach ($records as $record) {
            $this->assertArrayNotHasKey('tahun', $record, 'Data risiko tidak boleh memiliki dimensi waktu tahunan');
        }
    }

    /**
     * Memastikan relasi administratif Kapanewon dan Kalurahan mencakup seluruh 17 Kapanewon dan 75 Kalurahan.
     */
    public function test_administrative_hierarchy_consistency(): void
    {
        $riskService = app(FloodRiskService::class);
        $dimWilayah = $riskService->getDimWilayah();

        $this->assertCount(75, $dimWilayah, 'Tepat 75 Kalurahan harus terdaftar pada dimensi wilayah');

        $kapanewons = array_unique(array_map(static fn (array $d): string => $d['kecamatan'], $dimWilayah));
        $this->assertCount(17, $kapanewons, 'Tepat 17 Kapanewon harus menaungi 75 Kalurahan');

        // Pastikan setiap Kalurahan terasosiasi ke Kapanewon yang valid
        foreach ($dimWilayah as $item) {
            $this->assertNotEmpty($item['desa']);
            $this->assertNotEmpty($item['kecamatan']);
            $this->assertContains($item['kecamatan'], $kapanewons);
        }
    }

    /**
     * Memastikan 9 stasiun pemantau hujan spasial valid dan tidak mengarang relasi ke kalurahan tertentu.
     */
    public function test_rainfall_stations_are_nine_points_without_artificial_kalurahan_fk(): void
    {
        $stationService = app(RainfallStationService::class);
        $stations = $stationService->getStationsTabular();

        $this->assertCount(9, $stations);
        foreach ($stations as $st) {
            $this->assertArrayNotHasKey('kode_desa', $st, 'Stasiun tidak boleh memiliki foreign key kalurahan buatan');
            $this->assertArrayNotHasKey('id_kalurahan', $st, 'Stasiun tidak boleh memiliki foreign key kalurahan buatan');
        }
    }
}
