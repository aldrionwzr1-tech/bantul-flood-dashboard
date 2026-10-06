<?php

namespace Tests\Feature;

use Tests\TestCase;

class DashboardDataTest extends TestCase
{
    public function test_dashboard_data_exposes_only_the_validated_map_layers(): void
    {
        $response = $this->getJson('/api/dashboard');

        $response->assertOk()
            ->assertJsonPath('limitations.riskGeometryCount', 249)
            ->assertJsonPath('limitations.truncatedSettlementGeometries', 15)
            ->assertJsonPath('limitations.riskCrsConfirmed', false)
            ->assertJsonPath('limitations.riskMapStatus', 'QC_ONLY')
            ->assertJsonPath('limitations.tahap6Status', 'FINAL_WITH_DOCUMENTED_SOURCE_LIMITATION')
            ->assertJsonPath('limitations.priorityMapEnabled', false)
            ->assertJsonPath('limitations.predictionEnabled', false);

        $payload = $response->json();

        $this->assertCount(9, $payload['geospatial']['stations']['features']);
        $this->assertCount(70, $payload['geospatial']['kalurahan']['features']);
        $this->assertCount(7, $payload['geospatial']['kapanewon']['features']);
        $this->assertCount(75, $payload['sources']['kalurahan']);
        $this->assertCount(17, $payload['sources']['kapanewon']);
        $this->assertCount(4, $payload['sources']['insights']);
        $this->assertCount(4, $payload['sources']['geospatialStatus']);
        $areaRainfallEstimates = $payload['sources']['areaRainfallEstimates'];
        $this->assertCount(460, $areaRainfallEstimates);
        $estimateYears = array_values(array_unique(array_map(
            static fn (array $row): int => (int) $row['tahun'],
            $areaRainfallEstimates,
        )));
        sort($estimateYears);
        $this->assertSame([2021, 2022, 2023, 2024, 2025], $estimateYears);
        $ngestiharjoEstimate = array_values(array_filter(
            $areaRainfallEstimates,
            static fn (array $row): bool => $row['tingkat_wilayah'] === 'KALURAHAN'
                && $row['wilayah'] === 'Ngestiharjo'
                && (int) $row['tahun'] === 2021,
        ))[0];
        $this->assertSame('IDW_POWER_2_TITIK_REPRESENTATIF', $ngestiharjoEstimate['metode_estimasi']);
        $this->assertSame('ESTIMASI_SPASIAL_TIDAK_RESMI', $ngestiharjoEstimate['status_estimasi']);
        $this->assertSame('9', $ngestiharjoEstimate['jumlah_lokasi_stasiun']);
        $this->assertCount(25, array_filter(
            $areaRainfallEstimates,
            static fn (array $row): bool => $row['metode_geometri_wilayah'] === 'PROXY_CENTROID_KAPANEWON',
        ));
        $this->assertArrayNotHasKey('risk', $payload['geospatial']);
        $this->assertSame('FINAL_WITH_DOCUMENTED_SOURCE_LIMITATION', $payload['stage6Quality'][0]['status']);
        $this->assertCount(5, $payload['analytics']['annual']);
        $this->assertCount(12, $payload['analytics']['monthly']);
        $this->assertCount(9, $payload['analytics']['stations']);
        $this->assertCount(17, $payload['analytics']['risk']);
        $this->assertCount(5, $payload['analytics']['riskClass']);
        $this->assertCount(4, $payload['analytics']['settlement']);
        $this->assertCount(9, $payload['analytics']['settlementQuality']);
        $this->assertSame('2427.2615384615387', $payload['analytics']['annual'][0]['rata_rata_mm']);
        $this->assertSame('Januari', $payload['analytics']['monthly'][0]['nama_bulan']);
        $this->assertSame('383.28170731707314', $payload['analytics']['monthly'][0]['mean_mm']);
        $this->assertSame('469.9384615384615', $payload['analytics']['stations'][0]['mean_mm']);
        $this->assertSame('2.75', $payload['analytics']['risk'][0]['skor_risiko_deskriptif']);
        $this->assertSame('68.0', $payload['analytics']['riskClass'][0]['jumlah_record_eda']);
        $this->assertCount(75, $payload['sources']['dimWilayah']);
        $this->assertCount(675, $payload['sources']['settlementKalurahanLong']);
        $this->assertCount(153, $payload['sources']['settlementKapanewonLong']);
        $this->assertCount(249, $payload['sources']['riskRecords']);
        $this->assertCount(63, $payload['sources']['riskKapanewonClassDist']);
        $this->assertCount(72, $payload['sources']['riskKalurahanSummary']);
        $this->assertCount(17, $payload['sources']['riskKapanewonSummary']);
        $this->assertSame('994.107181444', $payload['analytics']['settlement'][0]['total_nilai']);
        $this->assertSame('0.0', $payload['analytics']['settlementQuality'][0]['valid_pct']);
    }
}
