<?php

namespace Tests\Feature;

use App\Services\FloodRiskService;
use App\Services\RainfallStationService;
use App\Services\VulnerableSettlementService;
use Tests\TestCase;

class DataIntegrationAuditTest extends TestCase
{
    public function test_dimension_wilayah_and_settlement_api_grain_consistency(): void
    {
        $settlementService = app(VulnerableSettlementService::class);

        $kalTabular = $settlementService->getKalurahanTabular(2023);
        $kapTabular = $settlementService->getKapanewonTabular(2023);
        $kalLong = $settlementService->getKalurahanLong();
        $kapLong = $settlementService->getKapanewonLong();

        // 75 Kalurahan resmi, 17 Kapanewon resmi
        $this->assertCount(75, $kalTabular);
        $this->assertCount(17, $kapTabular);

        // 75 Kalurahan x 9 Tahun (2016-2024) = 675
        $this->assertCount(675, $kalLong);
        // 17 Kapanewon x 9 Tahun (2016-2024) = 153
        $this->assertCount(153, $kapLong);

        // Pastikan tidak ada duplikasi kunci wilayah + tahun
        $kalKeys = [];
        foreach ($kalLong as $row) {
            $key = $row['key_wilayah'] . '_' . $row['tahun'];
            $this->assertArrayNotHasKey($key, $kalKeys, "Duplikasi terdeteksi pada kalurahan long: {$key}");
            $kalKeys[$key] = true;
        }

        $kapKeys = [];
        foreach ($kapLong as $row) {
            $key = $row['key_wilayah'] . '_' . $row['tahun'];
            $this->assertArrayNotHasKey($key, $kapKeys, "Duplikasi terdeteksi pada kapanewon long: {$key}");
            $kapKeys[$key] = true;
        }
    }

    public function test_flood_risk_auditable_mapping_preserves_unmatched_records(): void
    {
        $riskService = app(FloodRiskService::class);
        $settlementService = app(VulnerableSettlementService::class);

        $kalLong = $settlementService->getKalurahanLong();
        $validKalurahan = array_map(static fn (array $row): string => (string) ($row['wilayah'] ?? ''), $kalLong);

        $records = $riskService->getRiskRecords($validKalurahan);

        // Tepat 249 poligon zona risiko banjir
        $this->assertCount(249, $records);

        $matched = array_filter($records, static fn (array $r): bool => $r['status_match_kalurahan'] === 'MATCHED');
        $unmatched = array_filter($records, static fn (array $r): bool => $r['status_match_kalurahan'] === 'UNMATCHED');

        // Setelah standardisasi whitespace yang aman pada Tahap 1, seluruh 249 poligon terhubung (100% MATCHED)
        // termasuk variasi penulisan spasi kata majemuk: Karang Tengah, Kebon Agung, Sumber Agung
        $this->assertCount(249, $matched);
        $this->assertCount(0, $unmatched);

        // Pastikan nama asli desa tetap dipertahankan pada representasi record (tidak diubah display namenya)
        $desas = array_unique(array_map(static fn (array $r): string => $r['desa'], $records));
        $this->assertContains('Karang Tengah', $desas);
        $this->assertContains('Kebon Agung', $desas);
        $this->assertContains('Sumber Agung', $desas);

        // Pastikan ID risiko tetap utuh dan berurutan
        $this->assertSame('RISK_0001', $records[0]['risk_record_id']);
        $this->assertSame('RISK_0249', $records[248]['risk_record_id']);
    }

    public function test_rainfall_station_spatial_and_observation_identity_matching(): void
    {
        $stationService = app(RainfallStationService::class);
        $stationsTabular = $stationService->getStationsTabular();

        // Tepat 9 titik stasiun pemantau spasial WFS
        $this->assertCount(9, $stationsTabular);

        $stationNames = array_map(static fn (array $s): string => $s['namobj'], $stationsTabular);
        sort($stationNames);

        $expectedNames = [
            'Stasiun Barongan',
            'Stasiun Dlingo',
            'Stasiun Gandok',
            'Stasiun Gedongan',
            'Stasiun Kota Gede',
            'Stasiun Nyemengan',
            'Stasiun Piyungan',
            'Stasiun Pundong',
            'Stasiun Sedayu',
        ];
        $this->assertSame($expectedNames, $stationNames);

        // Pastikan seluruh stasiun berstatus VALID_EPSG_4326 dengan koordinat Bantul
        foreach ($stationsTabular as $st) {
            $this->assertSame('VALID_EPSG_4326', $st['status_koordinat']);
            $lng = (float) $st['longitude'];
            $lat = (float) $st['latitude'];
            $this->assertGreaterThan(110.15, $lng);
            $this->assertLessThan(110.55, $lng);
            $this->assertGreaterThan(-8.10, $lat);
            $this->assertLessThan(-7.75, $lat);
        }
    }

    public function test_temporal_period_alignment_and_no_unit_conflicts(): void
    {
        $settlementService = app(VulnerableSettlementService::class);

        // Permukiman tren: 2020-2023 (4 tahun)
        $trend = $settlementService->getSettlementTrend();
        $this->assertCount(4, $trend);
        $trendYears = array_column($trend, 'tahun');
        $this->assertSame(['2020', '2021', '2022', '2023'], $trendYears);

        // Satuan total permukiman rawan dalam hektare (ha): ~900-1000 ha
        foreach ($trend as $t) {
            $totalHa = (float) $t['total_nilai'];
            $this->assertGreaterThan(500.0, $totalHa);
            $this->assertLessThan(1500.0, $totalHa);
        }

        // Permukiman kelengkapan: 2016-2024 (9 tahun)
        $completeness = $settlementService->getSettlementCompleteness();
        $this->assertCount(9, $completeness);
        $compYears = array_column($completeness, 'tahun');
        $this->assertSame(['2016', '2017', '2018', '2019', '2020', '2021', '2022', '2023', '2024'], $compYears);
    }
}
