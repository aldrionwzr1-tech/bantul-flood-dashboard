<?php

namespace Tests\Feature;

use App\Models\FactPermukimanRawan;
use App\Services\VulnerableSettlementService;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Regresi Tahap P6: audit konsistensi data permukiman 2024 (Kalurahan vs Kapanewon).
 */
class SettlementYearAuditTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_classification_distinguishes_zero_null_empty_and_values(): void
    {
        $this->assertSame('KAPANEWON_MISSING_KALURAHAN_ZERO', VulnerableSettlementService::classifySettlementCoverage(null, [0, 0.0, '0']));
        $this->assertSame('KAPANEWON_MISSING_KALURAHAN_ZERO', VulnerableSettlementService::classifySettlementCoverage('', [0, 0]));
        $this->assertSame('KAPANEWON_MISSING_KALURAHAN_VALUE', VulnerableSettlementService::classifySettlementCoverage(null, [0, 12.5]));
        $this->assertSame('KAPANEWON_MISSING_KALURAHAN_MIXED', VulnerableSettlementService::classifySettlementCoverage(null, [null, 0]));
        $this->assertSame('NO_KALURAHAN_ROWS', VulnerableSettlementService::classifySettlementCoverage(null, []));
        $this->assertSame('CONSISTENT_ZERO', VulnerableSettlementService::classifySettlementCoverage(0, [0, 0]));
        $this->assertSame('CONSISTENT', VulnerableSettlementService::classifySettlementCoverage(30, [10, 20]));
        $this->assertSame('SUM_MISMATCH', VulnerableSettlementService::classifySettlementCoverage(30, [10, 10]));
    }

    public function test_2024_audit_detects_zero_filled_pending_kapanewon(): void
    {
        $audit = app(VulnerableSettlementService::class)->auditSettlementYear(2024);

        $this->assertSame(2024, $audit['year']);
        $this->assertSame(17, $audit['total_kapanewon']);
        $this->assertSame(4, $audit['summary']['KAPANEWON_MISSING_KALURAHAN_ZERO'] ?? 0);
        $this->assertSame(13, $audit['summary']['CONSISTENT'] ?? 0);
        $this->assertSame(0, $audit['summary']['SUM_MISMATCH'] ?? 0);

        $pending = collect($audit['rows'])->where('classification', 'KAPANEWON_MISSING_KALURAHAN_ZERO');
        $this->assertEqualsCanonicalizing(['Dlingo', 'Piyungan', 'Pleret', 'Sedayu'], $pending->pluck('kapanewon')->all());

        foreach ($pending as $row) {
            $this->assertSame($row['kalurahan_count'], $row['kalurahan_zero'], 'Semua Kalurahan pending bernilai nol.');
            $this->assertSame(0, $row['kalurahan_value']);
            $this->assertTrue($row['kapanewon_raw'] === null || $row['kapanewon_raw'] === '', 'Kapanewon tidak memiliki nilai.');
        }
    }

    public function test_2024_zero_and_missing_are_distinguished_in_audit_output(): void
    {
        $audit = app(VulnerableSettlementService::class)->auditSettlementYear(2024);
        $rows = collect($audit['rows']);

        $zeroFilled = $rows->where('classification', 'KAPANEWON_MISSING_KALURAHAN_ZERO');
        $consistent = $rows->where('classification', 'CONSISTENT');

        $this->assertGreaterThan(0, $zeroFilled->sum('kalurahan_zero'));
        $this->assertSame(0, $zeroFilled->sum('kalurahan_value'));
        $this->assertGreaterThan(0, $consistent->sum('kalurahan_value'));
    }

    public function test_audit_command_is_read_only(): void
    {
        $before = FactPermukimanRawan::count();

        $this->artisan('bantul:audit-settlement-year', ['year' => 2024, '--json' => true])
            ->assertExitCode(0);

        $this->assertSame($before, FactPermukimanRawan::count());
    }
}
