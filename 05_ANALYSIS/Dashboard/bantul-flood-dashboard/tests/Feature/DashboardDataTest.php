<?php

namespace Tests\Feature;

use App\Models\FactRisikoBanjir;
use App\Models\DimStasiun;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class DashboardDataTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Bersihkan cache agar tidak ada data WFS lama yang menginterferensi
        Cache::flush();

        // Pastikan data geospasial tersedia di DB (import jika kosong)
        if (FactRisikoBanjir::count() === 0 || DimStasiun::count() === 0) {
            $this->artisan('bantul:import-geospatial');
        }
    }

    public function test_dashboard_data_exposes_only_the_validated_map_layers(): void
    {
        $response = $this->getJson('/api/dashboard');

        $response->assertOk()
            ->assertJsonPath('limitations.riskGeometryCount', 249)
            ->assertJsonPath('limitations.truncatedSettlementGeometries', 0)
            ->assertJsonPath('limitations.riskCrsConfirmed', true)
            ->assertJsonPath('limitations.riskMapStatus', 'API_PRIMARY')
            ->assertJsonPath('limitations.tahap6Status', 'FINAL_WITH_DOCUMENTED_SOURCE_LIMITATION')
            ->assertJsonPath('limitations.priorityMapEnabled', false)
            ->assertJsonPath('limitations.predictionEnabled', false)
            ->assertJsonPath('meta.sourceStatus.risk', 'DATABASE')
            ->assertJsonPath('meta.sourceStatus.settlement', 'DATABASE')
            ->assertJsonPath('meta.sourceStatus.stations', 'DATABASE')
            ->assertJsonPath('meta.sourceStatus.rainfall', 'DATABASE');

        $payload = $response->json();

        $this->assertCount(9, $payload['geospatial']['stations']['features']);
        $this->assertCount(75, $payload['geospatial']['kalurahan']['features']);
        $this->assertCount(17, $payload['geospatial']['kapanewon']['features']);
        $this->assertCount(75, $payload['sources']['kalurahan']);
        $this->assertCount(17, $payload['sources']['kapanewon']);
        $this->assertCount(4, $payload['sources']['insights']);
        $this->assertCount(249, $payload['sources']['riskRecords']);
        $this->assertSame([
            'risk_record_id', 'kode_desa', 'desa', 'kode_kec', 'kecamatan', 'trisk',
            'skor_trisk', 'key_desa', 'key_region', 'status_match_kalurahan',
        ], array_keys($payload['sources']['riskRecords'][0]));
        $this->assertArrayNotHasKey('geometry', $payload['sources']['riskRecords'][0]);
        $this->assertCount(75, $payload['sources']['areaDimension']);
        $this->assertCount(675, $payload['sources']['settlementKalurahanLong']);
        $this->assertCount(153, $payload['sources']['settlementKapanewonLong']);
        $this->assertSame(249, count(array_filter($payload['sources']['riskRecords'], static fn (array $row): bool => $row['status_match_kalurahan'] === 'MATCHED')));
        $this->assertSame(0, count(array_filter($payload['sources']['riskRecords'], static fn (array $row): bool => $row['status_match_kalurahan'] === 'UNMATCHED')));
        $this->assertCount(4, $payload['sources']['geospatialStatus']);
        $this->assertArrayNotHasKey('risk', $payload['geospatial']);
        $this->assertSame('FINAL_WITH_DOCUMENTED_SOURCE_LIMITATION', $payload['stage6Quality'][0]['status']);
        $this->assertCount(5, $payload['analytics']['annual']);
        $this->assertCount(12, $payload['analytics']['monthly']);
        $this->assertCount(9, $payload['analytics']['stations']);
        $this->assertCount(17, $payload['analytics']['risk']);
        $this->assertCount(5, $payload['analytics']['riskClass']);
        $this->assertCount(4, $payload['analytics']['settlement']);
        $this->assertCount(9, $payload['analytics']['settlementQuality']);
        $this->assertEqualsWithDelta(2427.26, (float) $payload['analytics']['annual'][0]['rata_rata_mm'], 0.01);
        $this->assertSame('Januari', $payload['analytics']['monthly'][0]['nama_bulan']);
        $this->assertEqualsWithDelta(383.28, (float) $payload['analytics']['monthly'][0]['mean_mm'], 0.01);
        $this->assertEqualsWithDelta(3054.60, (float) $payload['analytics']['stations'][0]['mean_mm'], 0.01);
        $this->assertSame('2.75', $payload['analytics']['risk'][0]['skor_risiko_deskriptif']);
        $this->assertSame('68.0', $payload['analytics']['riskClass'][0]['jumlah_record_eda']);
        $this->assertEqualsWithDelta(994.11, (float) $payload['analytics']['settlement'][0]['total_nilai'], 0.01);
        $this->assertSame('0.0', $payload['analytics']['settlementQuality'][0]['valid_pct']);
    }
}