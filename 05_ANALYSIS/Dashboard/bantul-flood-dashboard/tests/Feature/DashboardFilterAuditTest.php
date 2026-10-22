<?php

namespace Tests\Feature;

use App\Services\FloodRiskService;
use App\Services\RainfallDataService;
use App\Services\RainfallStationService;
use App\Services\VulnerableSettlementService;
use Tests\TestCase;

class DashboardFilterAuditTest extends TestCase
{
    /**
     * Memastikan dataset curah hujan historis hanya mencakup 2021-2025 dan tahun 2026 belum tersedia.
     */
    public function test_year_coverage_for_rainfall_and_unavailability_of_2026(): void
    {
        $rainfallService = app(RainfallDataService::class);
        $annual = $rainfallService->getAnnualSummary();
        $years = array_map(static fn (array $row): string => (string) $row['tahun'], $annual);

        $this->assertContains('2021', $years);
        $this->assertContains('2022', $years);
        $this->assertContains('2023', $years);
        $this->assertContains('2024', $years);
        $this->assertContains('2025', $years);
        $this->assertNotContains('2026', $years, 'Tahun 2026 tidak boleh ada pada dataset curah hujan');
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
