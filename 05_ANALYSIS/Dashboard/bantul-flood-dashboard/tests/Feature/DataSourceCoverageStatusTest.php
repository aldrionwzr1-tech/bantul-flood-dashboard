<?php

namespace Tests\Feature;

use App\Models\DimKalurahan;
use App\Models\DimKapanewon;
use App\Models\FactCurahHujan;
use App\Models\FactCurahHujanInterpolasi;
use App\Services\AppCycleSyncService;
use App\Services\RainfallDataService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Regresi 2G.14: status cakupan (coverage) terpisah dari status sinkronisasi.
 */
class DataSourceCoverageStatusTest extends TestCase
{
    private string $tempStateFile;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        $this->tempStateFile = sys_get_temp_dir().'/bantul_coverage_'.uniqid().'.json';
        $cycle = new AppCycleSyncService($this->tempStateFile);
        $cycle->markSyncCompleted([
            'status' => 'SUCCESS', 'synced_count' => 22, 'failed_count' => 0, 'total_indicators' => 22, 'duration_sec' => 1.0,
        ]);
        $this->app->singleton(AppCycleSyncService::class, fn () => $cycle);
    }

    protected function tearDown(): void
    {
        app(RainfallDataService::class)->clearCache();
        @unlink($this->tempStateFile);
        Cache::flush();
        parent::tearDown();
    }

    private function source(string $name): array
    {
        $payload = $this->getJson('/api/dashboard')->assertStatus(200)->json();
        foreach ($payload['meta']['dataSources'] ?? [] as $source) {
            if (($source['source_name'] ?? '') === $name) {
                return $source;
            }
        }

        $this->fail("Sumber tidak ditemukan: {$name}");
    }

    private function seedFullRainfallYear(): void
    {
        FactCurahHujan::query()->delete();
        $groups = config('bantul.rainfall_indicators', []);
        $now = now();
        $rows = [];

        foreach ($groups as $group) {
            foreach ($group['id_data'] ?? [] as $base) {
                for ($bulan = 0; $bulan <= 12; $bulan++) {
                    $rows[] = [
                        'id_data' => $bulan === 0 ? $base : $base.'.'.str_pad((string) $bulan, 3, '0', STR_PAD_LEFT),
                        'nama_indikator' => 'Uji cakupan',
                        'tahun' => 2024,
                        'bulan' => $bulan,
                        'jenis_periode' => $bulan === 0 ? 'TAHUNAN' : 'BULANAN',
                        'curah_hujan_mm' => 100.0,
                        'status_data' => 'tetap',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('fact_curah_hujan')->insert($chunk);
        }
        app(RainfallDataService::class)->clearCache();
    }

    public function test_rainfall_coverage_is_partial_with_seeded_data(): void
    {
        $source = $this->source('Satu Data Bantul - Curah Hujan');

        $this->assertSame('PARTIAL', $source['coverage_status']);
        $this->assertSame(1430, (int) $source['coverage_detail']['expected_cells']);
        $this->assertSame(1064, (int) $source['coverage_detail']['valid_cells']);
        $this->assertEqualsWithDelta(74.4, (float) $source['coverage_detail']['coverage_pct'], 0.1);
    }

    public function test_api_success_does_not_imply_full_coverage(): void
    {
        DB::table('api_sync_logs')->insert([
            'cycle_id' => 'cycle_coverage_test',
            'executed_at' => now(),
            'id_data' => '1.03.0008',
            'sync_status' => 'SUCCESS',
            'record_count' => 65,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $source = $this->source('Satu Data Bantul - Curah Hujan');

        $this->assertSame('SUCCESS', $source['status']);
        $this->assertSame('PARTIAL', $source['coverage_status']);
        $this->assertNotSame($source['status'], $source['coverage_status']);
    }

    public function test_rainfall_coverage_full_then_partial_from_actual_cells(): void
    {
        $this->seedFullRainfallYear();

        $this->assertSame('SUCCESS', $this->source('Satu Data Bantul - Curah Hujan')['coverage_status']);

        DB::table('fact_curah_hujan')->where('id_data', '1.03.0008.001')->update(['curah_hujan_mm' => null]);
        app(RainfallDataService::class)->clearCache();

        $this->assertSame('PARTIAL', $this->source('Satu Data Bantul - Curah Hujan')['coverage_status']);
    }

    public function test_rainfall_coverage_not_evaluated_without_data(): void
    {
        FactCurahHujan::query()->delete();
        app(RainfallDataService::class)->clearCache();

        $source = $this->source('Satu Data Bantul - Curah Hujan');

        $this->assertSame('NOT_EVALUATED', $source['coverage_status']);
        $this->assertArrayHasKey('reason', $source['coverage_detail']);
    }

    public function test_idw_coverage_success_from_seeded_results(): void
    {
        $source = $this->source('Interpolasi IDW (turunan)');

        $this->assertSame('SUCCESS', $source['coverage_status']);
        $this->assertSame(92, (int) $source['coverage_detail']['rows']);
        $this->assertSame(DimKapanewon::count() + DimKalurahan::count(), (int) $source['coverage_detail']['expected_rows']);
    }

    public function test_idw_coverage_partial_when_year_is_partial(): void
    {
        FactCurahHujanInterpolasi::query()->update(['status_estimasi' => 'ESTIMASI_SPASIAL_PARSIAL']);

        $this->assertSame('PARTIAL', $this->source('Interpolasi IDW (turunan)')['coverage_status']);
    }

    public function test_idw_coverage_no_data_without_results(): void
    {
        FactCurahHujanInterpolasi::query()->delete();

        $this->assertSame('NO_DATA', $this->source('Interpolasi IDW (turunan)')['coverage_status']);
    }

    public function test_idw_coverage_not_evaluated_when_station_metadata_incomplete(): void
    {
        FactCurahHujanInterpolasi::query()->update(['jumlah_stasiun_pengamat' => 1]);

        $this->assertSame('NOT_EVALUATED', $this->source('Interpolasi IDW (turunan)')['coverage_status']);
    }
}
