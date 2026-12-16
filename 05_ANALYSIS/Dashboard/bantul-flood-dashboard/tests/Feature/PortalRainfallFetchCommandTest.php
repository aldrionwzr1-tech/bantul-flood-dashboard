<?php

namespace Tests\Feature;

use App\Models\PortalRainfallFetch;
use App\Models\PortalRainfallValue;
use App\Services\PortalRainfallImportService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Regresi Tahap P14D: fetch, kalibrasi, dan persist data portal.
 * Tidak pernah memanggil portal nyata (Http::fake).
 */
class PortalRainfallFetchCommandTest extends TestCase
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
            'bantul.portal_rainfall_retry' => 2,
            'bantul.portal_rainfall_delay_ms' => 0,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fixtureItems(): array
    {
        preg_match('/dataFromPHP\s*=\s*(\[.*?\]);/s', $this->validHtml, $m);

        return json_decode($m[1], true);
    }

    private function alignFactWithFixture(): void
    {
        foreach ($this->fixtureItems() as $index => $item) {
            if ($index === 0) {
                continue;
            }
            $month = $index; // items[1] = Januari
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

    private function factChecksum(): string
    {
        return hash('sha256', (string) json_encode(DB::table('fact_curah_hujan')->orderBy('id')->get()));
    }

    public function test_fetch_success_calibration_pass_and_persist(): void
    {
        $this->alignFactWithFixture();
        $factBefore = $this->factChecksum();
        Http::fake(['*' => Http::response($this->validHtml, 200)]);

        $this->artisan('bantul:fetch-portal-rainfall', ['--indicator' => ['1.03.0013']])->assertExitCode(0);

        $fetch = PortalRainfallFetch::first();
        $this->assertNotNull($fetch);
        $this->assertSame('VALID', $fetch->structure_status);
        $this->assertSame('PASS', $fetch->calibration_status);
        $this->assertSame(12, PortalRainfallValue::where('fetch_id', $fetch->id)->count());

        $jan = PortalRainfallValue::where('bulan', 1)->first();
        $this->assertEqualsWithDelta(445.9, (float) $jan->nilai, 0.0001);

        $nov = PortalRainfallValue::where('bulan', 11)->first();
        $this->assertTrue($nov->is_missing);
        $this->assertNull($nov->nilai);

        $jul = PortalRainfallValue::where('bulan', 7)->first();
        $this->assertTrue($jul->is_zero);
        $this->assertFalse($jul->is_missing);

        $this->assertSame($factBefore, $this->factChecksum(), 'fact_curah_hujan tidak boleh berubah.');
    }

    public function test_fetch_failure_is_reported_without_persist(): void
    {
        Http::fake(['*' => Http::response('Server Error', 500)]);

        $this->artisan('bantul:fetch-portal-rainfall', ['--indicator' => ['1.03.0013']])->assertExitCode(1);

        $this->assertSame(0, PortalRainfallFetch::count());
        Http::assertSentCount(2); // retry terbatas = 2 percobaan
    }

    public function test_timeout_is_handled(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out'));

        $this->artisan('bantul:fetch-portal-rainfall', ['--indicator' => ['1.03.0013']])->assertExitCode(1);

        $this->assertSame(0, PortalRainfallFetch::count());
    }

    public function test_identical_html_is_idempotent(): void
    {
        $this->alignFactWithFixture();
        Http::fake(['*' => Http::response($this->validHtml, 200)]);

        $this->artisan('bantul:fetch-portal-rainfall', ['--indicator' => ['1.03.0013']])->assertExitCode(0);
        $this->artisan('bantul:fetch-portal-rainfall', ['--indicator' => ['1.03.0013']])->assertExitCode(0);

        $this->assertSame(1, PortalRainfallFetch::count());
        $this->assertSame(12, PortalRainfallValue::count());
    }

    public function test_new_html_creates_new_fetch(): void
    {
        $this->alignFactWithFixture();
        Http::fakeSequence()
            ->push($this->validHtml, 200)
            ->push(str_replace('445.9', '446.0', $this->validHtml), 200);

        $this->artisan('bantul:fetch-portal-rainfall', ['--indicator' => ['1.03.0013']])->assertExitCode(0);
        $this->artisan('bantul:fetch-portal-rainfall', ['--indicator' => ['1.03.0013']])->assertExitCode(0);

        $this->assertSame(2, PortalRainfallFetch::count());
        $this->assertSame(24, PortalRainfallValue::count());
    }

    public function test_parser_version_change_updates_same_fetch(): void
    {
        $this->alignFactWithFixture();
        Http::fake(['*' => Http::response($this->validHtml, 200)]);

        $this->artisan('bantul:fetch-portal-rainfall', ['--indicator' => ['1.03.0013']])->assertExitCode(0);
        $this->assertSame('v1', PortalRainfallFetch::first()->parser_version);

        $this->app->instance(PortalRainfallImportService::class, new PortalRainfallImportService(null, 'v2'));
        $this->artisan('bantul:fetch-portal-rainfall', ['--indicator' => ['1.03.0013']])->assertExitCode(0);

        $this->assertSame(1, PortalRainfallFetch::count());
        $this->assertSame('v2', PortalRainfallFetch::first()->fresh()->parser_version);
        $this->assertSame(12, PortalRainfallValue::count());
    }

    public function test_calibration_fail_does_not_store_latest_year(): void
    {
        // Tidak menyelaraskan fact dengan fixture -> nilai berbeda.
        Http::fake(['*' => Http::response($this->validHtml, 200)]);

        $this->artisan('bantul:fetch-portal-rainfall', ['--indicator' => ['1.03.0013']])->assertExitCode(1);

        $fetch = PortalRainfallFetch::first();
        $this->assertNotNull($fetch);
        $this->assertSame('FAIL', $fetch->calibration_status);
        $this->assertSame(0, PortalRainfallValue::count());
    }

    public function test_insufficient_comparison_periods(): void
    {
        DB::table('fact_curah_hujan')->where('id_data', 'like', '1.03.0013.%')->whereIn('tahun', [2024, 2025])->delete();
        for ($month = 1; $month <= 5; $month++) {
            DB::table('fact_curah_hujan')->insert([
                'id_data' => sprintf('1.03.0013.%03d', $month),
                'nama_indikator' => 'Sedikit data',
                'tahun' => 2024,
                'bulan' => $month,
                'jenis_periode' => 'BULANAN',
                'curah_hujan_mm' => 100.0,
                'status_data' => 'tetap',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        Http::fake(['*' => Http::response($this->validHtml, 200)]);

        $this->artisan('bantul:fetch-portal-rainfall', ['--indicator' => ['1.03.0013']])->assertExitCode(1);

        $fetch = PortalRainfallFetch::first();
        $this->assertSame('INSUFFICIENT', $fetch->calibration_status);
        $this->assertSame(0, PortalRainfallValue::count());
    }

    public function test_one_indicator_failure_does_not_stop_batch(): void
    {
        $html14 = str_replace('1.03.0013', '1.03.0014', $this->validHtml);
        Http::fake([
            '*data_id=1.03.0013*' => Http::response('Server Error', 500),
            '*data_id=1.03.0014*' => Http::response($html14, 200),
        ]);

        $this->artisan('bantul:fetch-portal-rainfall', [
            '--indicator' => ['1.03.0013', '1.03.0014'],
        ])->assertExitCode(1);

        $this->assertSame(0, PortalRainfallFetch::where('id_data', '1.03.0013')->count());
        $this->assertSame(1, PortalRainfallFetch::where('id_data', '1.03.0014')->count());
    }

    public function test_transaction_rolls_back_when_persist_fails(): void
    {
        $this->alignFactWithFixture();
        Http::fake(['*' => Http::response($this->validHtml, 200)]);

        DB::statement("CREATE TRIGGER fail_portal_value_insert BEFORE INSERT ON portal_rainfall_values BEGIN SELECT RAISE(ABORT, 'simulasi gagal'); END;");

        try {
            $this->artisan('bantul:fetch-portal-rainfall', ['--indicator' => ['1.03.0013']])->assertExitCode(1);
        } finally {
            DB::statement('DROP TRIGGER IF EXISTS fail_portal_value_insert');
        }

        $this->assertSame(0, PortalRainfallFetch::count(), 'Fetch harus ikut rollback.');
        $this->assertSame(0, PortalRainfallValue::count());
    }

    public function test_dry_run_does_not_persist(): void
    {
        Http::fake(['*' => Http::response($this->validHtml, 200)]);

        $this->artisan('bantul:fetch-portal-rainfall', ['--indicator' => ['1.03.0013'], '--dry-run' => true])->assertExitCode(0);

        $this->assertSame(0, PortalRainfallFetch::count());
    }
}
