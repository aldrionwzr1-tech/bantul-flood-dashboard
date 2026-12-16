<?php

namespace Tests\Feature;

use App\Models\FactCurahHujan;
use App\Services\RainfallDataService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Regresi Tahap P14I.5E: perlindungan nilai numerik historis dari NULL API.
 */
class RainfallHistoricalProtectionTest extends TestCase
{
    private string $tempJsonDir;

    private string $tempLog;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        $this->tempJsonDir = sys_get_temp_dir().'/bantul_hist_json_'.uniqid();
        @mkdir($this->tempJsonDir, 0755, true);
        $this->tempLog = sys_get_temp_dir().'/bantul_hist_log_'.uniqid().'.log';

        config([
            'bantul.rainfall_indicators' => [
                'Stasiun Pemantau' => ['instansi_code' => '10300', 'id_data' => ['1.03.0013']],
            ],
            'logging.channels.satu_data_sync' => ['driver' => 'single', 'path' => $this->tempLog],
        ]);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->tempJsonDir.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->tempJsonDir);
        @unlink($this->tempLog);

        app(RainfallDataService::class)->clearCache();
        Cache::flush();
        parent::tearDown();
    }

    /**
     * @param  array<int, array{year: string, value: string, status: string}>  $values
     */
    private function payload(array $values): array
    {
        return [
            'status' => 'success',
            'data' => [
                'count' => 1,
                'result' => [[
                    'id_data' => '1.03.0013.001',
                    'nama_data' => 'Januari',
                    'data_type' => 'variabel',
                    'data_unit' => 'Mm',
                    'value' => $values,
                ]],
            ],
        ];
    }

    private function runSync(array $values): void
    {
        Http::fake([
            'https://data.bantulkab.go.id/api/indikator/*' => Http::response($this->payload($values), 200),
        ]);

        (new RainfallDataService($this->tempJsonDir))->syncFromApi([
            'timeout' => 5,
            'delay_ms' => 0,
            'max_retries' => 1,
            'max_total_seconds' => 30,
        ]);
    }

    private function seedFact(int $year, int $month, ?float $value, string $status = 'tetap'): FactCurahHujan
    {
        return FactCurahHujan::updateOrCreate(
            [
                'id_data' => sprintf('1.03.0013.%03d', $month),
                'tahun' => $year,
                'bulan' => $month,
            ],
            [
                'nama_indikator' => 'Uji',
                'jenis_periode' => 'BULANAN',
                'curah_hujan_mm' => $value,
                'value_raw' => $value === null ? 'n/a' : (string) $value,
                'status_data' => $status,
            ]
        );
    }

    private function row(int $year, int $month): ?FactCurahHujan
    {
        return FactCurahHujan::where('id_data', sprintf('1.03.0013.%03d', $month))
            ->where('tahun', $year)
            ->first();
    }

    public function test_api_null_does_not_overwrite_existing_numeric_value(): void
    {
        $this->seedFact(2024, 1, 120.5);

        $this->runSync([['year' => '2024', 'value' => 'n/a', 'status' => 'tidakada']]);

        $row = $this->row(2024, 1);
        $this->assertEqualsWithDelta(120.5, (float) $row->curah_hujan_mm, 0.0001);
        $this->assertSame('tetap', $row->status_data);

        $this->assertFileExists($this->tempLog);
        $log = (string) file_get_contents($this->tempLog);
        $this->assertStringContainsString('retraction_candidate', $log);
        $this->assertStringContainsString('1.03.0013.001', $log);
        $this->assertStringContainsString('2024', $log);
    }

    public function test_numeric_revision_updates_existing_value(): void
    {
        $this->seedFact(2024, 1, 120.5);

        $this->runSync([['year' => '2024', 'value' => '135,0', 'status' => 'tetap']]);

        $this->assertEqualsWithDelta(135.0, (float) $this->row(2024, 1)->curah_hujan_mm, 0.0001);
    }

    public function test_new_period_with_null_is_inserted(): void
    {
        $this->runSync([['year' => '2027', 'value' => 'n/a', 'status' => 'tidakada']]);

        $row = $this->row(2027, 1);
        $this->assertNotNull($row);
        $this->assertNull($row->curah_hujan_mm);
        $this->assertSame('tidakada', $row->status_data);
    }

    public function test_existing_null_stays_null(): void
    {
        $this->seedFact(2024, 1, null, 'tidakada');

        $this->runSync([['year' => '2024', 'value' => 'n/a', 'status' => 'tidakada']]);

        $this->assertNull($this->row(2024, 1)->curah_hujan_mm);
    }

    public function test_existing_null_is_filled_by_numeric_value(): void
    {
        $this->seedFact(2024, 1, null, 'tidakada');

        $this->runSync([['year' => '2024', 'value' => '50,0', 'status' => 'tetap']]);

        $this->assertEqualsWithDelta(50.0, (float) $this->row(2024, 1)->curah_hujan_mm, 0.0001);
    }

    public function test_valid_zero_is_stored_and_may_replace_numeric_value(): void
    {
        $this->seedFact(2024, 1, 120.5);

        $this->runSync([['year' => '2024', 'value' => '0,00', 'status' => 'tetap']]);

        $row = $this->row(2024, 1);
        $this->assertEqualsWithDelta(0.0, (float) $row->curah_hujan_mm, 0.0001);
        $this->assertSame('tetap', $row->status_data);
    }

    public function test_adding_new_year_keeps_old_rows_unchanged(): void
    {
        $this->seedFact(2024, 1, 120.5);
        $this->seedFact(2025, 1, 130.25);

        $this->runSync([
            ['year' => '2024', 'value' => '120,5', 'status' => 'tetap'],
            ['year' => '2025', 'value' => '130,25', 'status' => 'tetap'],
            ['year' => '2026', 'value' => '140,75', 'status' => 'tetap'],
        ]);

        $this->assertEqualsWithDelta(120.5, (float) $this->row(2024, 1)->curah_hujan_mm, 0.0001);
        $this->assertEqualsWithDelta(130.25, (float) $this->row(2025, 1)->curah_hujan_mm, 0.0001);
        $this->assertEqualsWithDelta(140.75, (float) $this->row(2026, 1)->curah_hujan_mm, 0.0001);
    }

    public function test_retraction_candidate_not_logged_without_existing_value(): void
    {
        $this->runSync([['year' => '2027', 'value' => 'n/a', 'status' => 'tidakada']]);

        if (is_file($this->tempLog)) {
            $this->assertStringNotContainsString('retraction_candidate', (string) file_get_contents($this->tempLog));
        } else {
            $this->assertTrue(true);
        }
    }
}
