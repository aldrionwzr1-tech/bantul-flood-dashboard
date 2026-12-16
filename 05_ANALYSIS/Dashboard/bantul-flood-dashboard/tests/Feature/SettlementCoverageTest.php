<?php

namespace Tests\Feature;

use App\Models\FactPermukimanRawan;
use Tests\TestCase;

/**
 * Regresi Tahap 2F.7: nilai luas dan cakupan permukiman per tahun.
 */
class SettlementCoverageTest extends TestCase
{
    public function test_kapanewon_area_and_coverage_per_year(): void
    {
        $expected = [
            2020 => ['total' => 994.11, 'covered' => 17],
            2021 => ['total' => 994.13, 'covered' => 17],
            2022 => ['total' => 956.42, 'covered' => 17],
            2023 => ['total' => 900.00, 'covered' => 17],
            2024 => ['total' => 956.57, 'covered' => 13],
        ];

        foreach ($expected as $year => $exp) {
            $rows = FactPermukimanRawan::query()
                ->where('level_wilayah', 'KAPANEWON')
                ->where('tahun', $year)
                ->get();

            $this->assertCount(17, $rows, "Tahun {$year} harus memiliki 17 baris Kapanewon.");
            $valid = $rows->filter(static fn ($r): bool => $r->luas_permukiman_rawan_ha !== null);

            $this->assertSame($exp['covered'], $valid->count(), "Cakupan valid tahun {$year}.");
            $this->assertEqualsWithDelta(
                $exp['total'],
                (float) $valid->sum('luas_permukiman_rawan_ha'),
                0.01,
                "Total luas tahun {$year}."
            );
        }
    }

    public function test_2024_pending_kapanewon(): void
    {
        $pending = FactPermukimanRawan::query()
            ->where('level_wilayah', 'KAPANEWON')
            ->where('tahun', 2024)
            ->whereNull('luas_permukiman_rawan_ha')
            ->pluck('nama_wilayah')
            ->all();

        $this->assertEqualsCanonicalizing(['Dlingo', 'Piyungan', 'Pleret', 'Sedayu'], $pending);
    }
}
