<?php

namespace Tests\Feature;

use App\Models\PortalRainfallFetch;
use App\Models\PortalRainfallValue;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Regresi Tahap P14H.2A: output --json read-only tanpa persistensi.
 */
class PortalRainfallJsonOutputTest extends TestCase
{
    private string $validHtml;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->validHtml = (string) file_get_contents(base_path('tests/fixtures/portal_html/valid_2024_2025_2026.html'));
        config([
            'bantul.portal_rainfall_url' => 'https://portal.test/search/detail',
            'bantul.portal_rainfall_timeout' => 5,
            'bantul.portal_rainfall_retry' => 1,
            'bantul.portal_rainfall_delay_ms' => 0,
        ]);
    }

    private function alignFactWithFixture(): void
    {
        preg_match('/dataFromPHP\s*=\s*(\[.*?\]);/s', $this->validHtml, $m);
        $items = json_decode($m[1], true);

        foreach ($items as $index => $item) {
            if ($index === 0) {
                continue;
            }
            $month = $index;
            foreach ([2024 => 'first_value', 2025 => 'second_value'] as $year => $key) {
                DB::table('fact_curah_hujan')->updateOrInsert(
                    ['id_data' => sprintf('1.03.0013.%03d', $month), 'tahun' => $year, 'bulan' => $month],
                    [
                        'nama_indikator' => 'Fixture kalibrasi',
                        'jenis_periode' => 'BULANAN',
                        'curah_hujan_mm' => $item[$key],
                        'status_data' => 'tetap',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]
                );
            }
        }
    }

    /**
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function runJson(array $options = []): array
    {
        $exit = Artisan::call('bantul:fetch-portal-rainfall', array_merge([
            '--indicator' => ['1.03.0013'],
            '--json' => true,
        ], $options));

        $output = trim(Artisan::output());
        $decoded = json_decode($output, true);
        $this->assertIsArray($decoded, 'Output bukan JSON valid: '.$output);

        return [$exit, $decoded];
    }

    public function test_json_output_has_required_fields(): void
    {
        $this->alignFactWithFixture();
        Http::fake(['*' => Http::response($this->validHtml, 200)]);

        [$exit, $json] = $this->runJson();

        $this->assertSame(0, $exit);
        $this->assertTrue($json['dry_run']);
        $this->assertFalse($json['persisted']);
        $this->assertSame(1, $json['total']);
        $this->assertSame(1, $json['summary']['pass']);
        $this->assertSame(0, $json['summary']['fail']);

        $row = $json['results'][0];
        $this->assertSame('1.03.0013', $row['id_data']);
        $this->assertSame('10300', $row['instansi_code']);
        $this->assertSame(200, $row['http_status']);
        $this->assertSame('VALID', $row['parser_status']);
        $this->assertSame([2024, 2025, 2026], $row['years']);
        $this->assertSame(10, $row['numeric_values']);
        $this->assertSame(2, $row['missing_values']);
        $this->assertSame(10, $row['valid_months']);
        $this->assertSame('PASS', $row['calibration_status']);
        $this->assertNull($row['failure_reason']);
    }

    public function test_json_reports_invalid_structure(): void
    {
        Http::fake(['*' => Http::response((string) file_get_contents(base_path('tests/fixtures/portal_html/broken_json.html')), 200)]);

        [$exit, $json] = $this->runJson();

        $this->assertSame(1, $exit);
        $row = $json['results'][0];
        $this->assertSame('INVALID', $row['parser_status']);
        $this->assertStringContainsString('JSON', (string) $row['failure_reason']);
        $this->assertSame([], $row['years']);
    }

    public function test_json_reports_fetch_failure(): void
    {
        Http::fake(['*' => Http::response('Server Error', 500)]);

        [$exit, $json] = $this->runJson();

        $this->assertSame(1, $exit);
        $row = $json['results'][0];
        $this->assertSame(500, $row['http_status']);
        $this->assertSame('FETCH_FAILED', $row['parser_status']);
        $this->assertSame('HTTP 500', $row['failure_reason']);
        $this->assertSame(1, $json['summary']['fetch_failed']);
    }

    public function test_json_never_persists_even_without_dry_run_flag(): void
    {
        $this->alignFactWithFixture();
        Http::fake(['*' => Http::response($this->validHtml, 200)]);

        // Sengaja tanpa --dry-run: --json harus tetap read-only.
        [$exit] = $this->runJson();

        $this->assertSame(0, $exit);
        $this->assertSame(0, PortalRainfallFetch::count());
        $this->assertSame(0, PortalRainfallValue::count());
        $this->assertFalse(is_dir(storage_path('app/portal_rainfall_html')));
    }

    public function test_json_reports_unknown_indicator(): void
    {
        [$exit, $json] = $this->runJson(['--indicator' => ['9.99.9999']]);

        $this->assertSame(1, $exit);
        $this->assertSame('UNKNOWN_INDICATOR', $json['results'][0]['parser_status']);
        $this->assertSame(1, $json['summary']['fail']);
    }

    public function test_json_argument_error_is_still_valid_json(): void
    {
        $exit = Artisan::call('bantul:fetch-portal-rainfall', ['--json' => true]);
        $json = json_decode(trim(Artisan::output()), true);

        $this->assertSame(1, $exit);
        $this->assertIsArray($json);
        $this->assertArrayHasKey('error', $json);
        $this->assertSame([], $json['results']);
    }

    public function test_normal_table_output_unchanged(): void
    {
        Http::fake(['*' => Http::response($this->validHtml, 200)]);

        Artisan::call('bantul:fetch-portal-rainfall', [
            '--indicator' => ['1.03.0013'],
            '--dry-run' => true,
        ]);
        $output = Artisan::output();

        $this->assertStringContainsString('Indikator', $output);
        $this->assertStringContainsString('DRY_RUN', $output);
        $this->assertNull(json_decode(trim($output), true), 'Mode normal bukan JSON.');
    }
}
