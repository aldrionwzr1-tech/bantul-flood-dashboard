<?php

namespace Tests\Feature;

use App\Models\FactCurahHujanInterpolasi;
use App\Services\RainfallDataService;
use Tests\TestCase;

/**
 * Regresi Tahap 5.3B1: pemilihan tahun IDW multi-tahun.
 *
 * Tabel fact_curah_hujan_interpolasi dapat menyimpan beberapa tahun sekaligus
 * (riwayat tetap dipertahankan). Metadata IDW wajib menunjuk tahun yang benar:
 * tahun penuh terbaru diprioritaskan, tahun parsial hanya dipakai bila tidak ada
 * tahun penuh sama sekali.
 */
class IdwMultiYearSelectionTest extends TestCase
{
    private const STATUS_FULL = 'ESTIMASI_SPASIAL_TIDAK_RESMI';

    private const STATUS_PARTIAL = 'ESTIMASI_SPASIAL_PARSIAL';

    protected function setUp(): void
    {
        parent::setUp();
        FactCurahHujanInterpolasi::query()->delete();
    }

    private function createEstimate(
        int $tahun,
        string $status,
        string $wilayah = 'Bantul',
        string $level = 'KALURAHAN',
        float $mm = 2000.0,
        int $stations = 8,
        string $generatedAt = '2025-01-10 08:00:00'
    ): FactCurahHujanInterpolasi {
        return FactCurahHujanInterpolasi::create([
            'tingkat_wilayah' => $level,
            'wilayah' => $wilayah,
            'kecamatan' => $wilayah,
            'tahun' => $tahun,
            'curah_hujan_estimasi_mm' => $mm,
            'jarak_stasiun_terdekat_km' => 1.25,
            'jumlah_stasiun_pengamat' => $stations,
            'metode_estimasi' => 'IDW_POWER_2_TITIK_REPRESENTATIF',
            'status_estimasi' => $status,
            'generated_at' => $generatedAt,
        ]);
    }

    public function test_idw_metadata_uses_latest_full_year_when_multiple_years_coexist(): void
    {
        $this->createEstimate(2025, self::STATUS_FULL, 'Bantul', 'KALURAHAN', 2100.0, 8, '2025-01-10 08:00:00');
        $this->createEstimate(2026, self::STATUS_FULL, 'Bantul', 'KALURAHAN', 2300.0, 10, '2026-02-20 09:00:00');

        $res = $this->getJson('/api/geospatial/layers');
        $res->assertStatus(200);

        $this->assertSame('2026', $res->json('layers.rainfall.period'));
        $this->assertSame('FULL', $res->json('layers.rainfall.yearStatus'));
        $this->assertFalse($res->json('layers.rainfall.isPartial'));
        $this->assertSame(self::STATUS_FULL, $res->json('layers.rainfall.statusEstimasi'));
        $this->assertSame('derived:idw_curah_hujan_tahunan_2026', $res->json('layers.rainfall.typeName'));
        $this->assertSame(1, $res->json('layers.rainfall.featureCount'));
        $this->assertStringContainsString('10 stasiun', $res->json('layers.rainfall.method'));
        $this->assertSame('2026-02-20 09:00:00', $res->json('layers.rainfall.lastUpdated'));
    }

    public function test_partial_2026_does_not_override_full_2025_metadata_and_history_is_kept(): void
    {
        $this->createEstimate(2025, self::STATUS_FULL, 'Bantul', 'KALURAHAN', 2100.0, 8, '2025-01-10 08:00:00');
        $this->createEstimate(2026, self::STATUS_PARTIAL, 'Bantul', 'KALURAHAN', 900.0, 4, '2026-02-20 09:00:00');

        $res = $this->getJson('/api/geospatial/layers');
        $res->assertStatus(200);

        // Tahun parsial 2026 tidak boleh menggantikan tahun penuh 2025.
        $this->assertSame('2025', $res->json('layers.rainfall.period'));
        $this->assertSame('FULL', $res->json('layers.rainfall.yearStatus'));
        $this->assertFalse($res->json('layers.rainfall.isPartial'));
        $this->assertSame('2025-01-10 08:00:00', $res->json('layers.rainfall.lastUpdated'));
        $this->assertStringNotContainsString('PARSIAL', (string) $res->json('layers.rainfall.method'));

        // Riwayat multi-tahun tetap tersedia (tidak dihapus demi memperbaiki label).
        $estimates = app(RainfallDataService::class)->getAreaRainfallEstimates();
        $years = array_map(static fn (array $r): string => (string) $r['tahun'], $estimates);
        $this->assertContains('2025', $years);
        $this->assertContains('2026', $years);

        $row2026 = collect($estimates)->firstWhere('tahun', 2026);
        $this->assertNotNull($row2026);
        $this->assertSame(self::STATUS_PARTIAL, $row2026['status_estimasi']);
    }

    public function test_partial_year_is_used_only_when_no_full_year_exists(): void
    {
        $this->createEstimate(2026, self::STATUS_PARTIAL, 'Bantul', 'KALURAHAN', 900.0, 4, '2026-02-20 09:00:00');

        $res = $this->getJson('/api/geospatial/layers');
        $res->assertStatus(200);

        $this->assertSame('2026', $res->json('layers.rainfall.period'));
        $this->assertSame('PARTIAL', $res->json('layers.rainfall.yearStatus'));
        $this->assertTrue($res->json('layers.rainfall.isPartial'));
        $this->assertSame(self::STATUS_PARTIAL, $res->json('layers.rainfall.statusEstimasi'));
        $this->assertStringContainsString('PARSIAL', (string) $res->json('layers.rainfall.method'));
    }

    public function test_empty_idw_table_yields_unavailable_metadata(): void
    {
        $res = $this->getJson('/api/geospatial/layers');
        $res->assertStatus(200);

        $this->assertSame('Belum tersedia', $res->json('layers.rainfall.period'));
        $this->assertSame(0, $res->json('layers.rainfall.featureCount'));
        $this->assertNull($res->json('layers.rainfall.yearStatus'));
        $this->assertFalse($res->json('layers.rainfall.isPartial'));
        $this->assertNull($res->json('layers.rainfall.statusEstimasi'));
        $this->assertSame('derived:idw_curah_hujan_tahunan', $res->json('layers.rainfall.typeName'));
    }

    public function test_area_estimates_keep_distinct_values_per_year_for_same_region(): void
    {
        $this->createEstimate(2025, self::STATUS_FULL, 'Bantul', 'KAPANEWON', 2100.0, 8);
        $this->createEstimate(2026, self::STATUS_FULL, 'Bantul', 'KAPANEWON', 2300.0, 9);

        $estimates = app(RainfallDataService::class)->getAreaRainfallEstimates();
        $rows = collect($estimates)
            ->filter(fn (array $r): bool => $r['wilayah'] === 'Bantul' && $r['tingkat_wilayah'] === 'KAPANEWON')
            ->keyBy(fn (array $r): string => (string) $r['tahun']);

        $this->assertCount(2, $rows);
        $this->assertSame(2100.0, (float) $rows['2025']['curah_hujan_estimasi_mm']);
        $this->assertSame(2300.0, (float) $rows['2026']['curah_hujan_estimasi_mm']);
    }
}
