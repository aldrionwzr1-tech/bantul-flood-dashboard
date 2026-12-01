<?php

namespace Tests\Unit;

use App\Services\RainfallDataService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RainfallDataServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        app(RainfallDataService::class)->clearCache();
        parent::tearDown();
    }

    public function test_get_rainfall_records_parses_all_records_and_strictly_covers_2021_to_2025(): void
    {
        $service = app(RainfallDataService::class);
        $records = $service->getRainfallRecords(true);

        $this->assertCount(1430, $records);

        // Verify period bounds: only 2021 to 2025
        $years = array_unique(array_column($records, 'tahun'));
        sort($years);

        $this->assertSame([2021, 2022, 2023, 2024, 2025], $years);
        $this->assertNotContains(2019, $years);
        $this->assertNotContains(2020, $years);
        $this->assertNotContains(2026, $years);

        // Verify cache is populated
        $this->assertTrue(Cache::has('satu_data_rainfall_records'));
    }

    public function test_get_annual_summary_calculates_dynamically_with_cache(): void
    {
        $service = app(RainfallDataService::class);
        $annual = $service->getAnnualSummary(true);

        $this->assertCount(5, $annual);
        $this->assertSame('2021', $annual[0]['tahun']);
        $this->assertEqualsWithDelta(2427.26, (float) $annual[0]['mean_mm'], 0.01);
        $this->assertTrue(Cache::has('rainfall_annual_summary'));
    }

    public function test_get_monthly_summary_calculates_dynamically_with_correct_averages(): void
    {
        $service = app(RainfallDataService::class);
        $monthly = $service->getMonthlySummary(true);

        $this->assertCount(12, $monthly);
        $this->assertSame('Januari', $monthly[0]['nama_bulan']);
        $this->assertEqualsWithDelta(383.28, (float) $monthly[0]['mean_mm'], 0.01);
        $this->assertSame('82', $monthly[0]['jumlah_record']);

        $this->assertSame('Juli', $monthly[6]['nama_bulan']);
        $this->assertEqualsWithDelta(11.15, (float) $monthly[6]['mean_mm'], 0.01);
        $this->assertTrue(Cache::has('rainfall_monthly_summary'));
    }

    public function test_get_station_summary_calculates_9_stations_dynamically(): void
    {
        $service = app(RainfallDataService::class);
        $stations = $service->getStationSummary(true);

        $this->assertCount(9, $stations);
        $this->assertSame('Stasiun Gedongan', $stations[0]['nama_stasiun']);
        $this->assertSame('TAHUNAN', $stations[0]['jenis_periode']);
        $this->assertSame('5', $stations[0]['jumlah_record']);
        $this->assertEqualsWithDelta(3054.60, (float) $stations[0]['mean_mm'], 0.01);
        $this->assertTrue(Cache::has('rainfall_station_summary'));
    }

    public function test_analytics_methods_generate_valid_metrics(): void
    {
        $service = app(RainfallDataService::class);

        $annualAnalytics = $service->getAnnualAnalytics(true);
        $this->assertCount(5, $annualAnalytics);
        $this->assertEqualsWithDelta(2427.26, (float) $annualAnalytics[0]['rata_rata_mm'], 0.01);

        $monthlyAnalytics = $service->getMonthlyAnalytics(true);
        $this->assertCount(12, $monthlyAnalytics);

        $stationAnalytics = $service->getStationAnalytics(true);
        $this->assertCount(9, $stationAnalytics);
    }

    public function test_precomputed_json_does_not_shadow_newer_data(): void
    {
        $tempDir = storage_path('app/temp_test_rainfall_json');
        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        // Buat dummy raw JSON dengan nilai curah hujan yang berbeda
        $dummyData = [
            'status' => 'success',
            'data' => [
                'count' => 13,
                'result' => [
                    [
                        'id_data' => '1.03.9999',
                        'nama_data' => 'Jumlah curah hujan di stasiun pemantau Uji Coba menurut bulan',
                        'data_type' => 'indikator',
                        'data_unit' => 'Mm',
                        'value' => [
                            ['year' => '2021', 'value' => '9.999,00', 'status' => 'tetap'],
                        ],
                    ],
                ],
            ],
        ];

        file_put_contents($tempDir.'/1_03_9999.json', json_encode($dummyData));

        try {
            $customService = new RainfallDataService($tempDir);
            $annual = $customService->getAnnualSummary(true);

            // Statistik harus dihitung dari raw data baru (9999.0 mm), bukan tertutup oleh static fallback
            $this->assertCount(1, $annual);
            $this->assertEqualsWithDelta(9999.0, (float) $annual[0]['mean_mm'], 0.01);
        } finally {
            @unlink($tempDir.'/1_03_9999.json');
            @rmdir($tempDir);
        }
    }

    public function test_sync_from_api_successful_scenario(): void
    {
        $tempDir = storage_path('app/temp_sync_success_json');
        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $mockPayload = [
            'status' => 'success',
            'message' => 'Data detail retrieved successfully',
            'data' => [
                'count' => 13,
                'result' => [
                    [
                        'id_data' => '1.03.0008',
                        'nama_data' => 'Jumlah curah hujan di stasiun pemantau Ringinharjo menurut bulan',
                        'data_type' => 'indikator',
                        'data_unit' => 'Mm',
                        'value' => [
                            ['year' => '2021', 'value' => '1.537,00', 'status' => 'tetap'],
                            ['year' => '2022', 'value' => '2.878,00', 'status' => 'tetap'],
                            ['year' => '2023', 'value' => '936,50', 'status' => 'tetap'],
                            ['year' => '2024', 'value' => '3.196,20', 'status' => 'tetap'],
                            ['year' => '2025', 'value' => '2.032,20', 'status' => 'tetap'],
                        ],
                    ],
                ],
            ],
        ];

        Http::fake([
            'https://data.bantulkab.go.id/api/indikator/*' => Http::response($mockPayload, 200),
        ]);

        try {
            $service = new RainfallDataService($tempDir);
            $report = $service->syncFromApi(['timeout' => 5, 'delay_ms' => 0]);

            $this->assertSame('SUCCESS', $report['status']);
            $this->assertSame(22, $report['total_indicators']);
            $this->assertSame(22, $report['synced_count']);
            $this->assertSame(0, $report['failed_count']);

            // Verifikasi file berhasil tersimpan secara atomik
            $this->assertFileExists($tempDir.'/1_03_0008.json');
            $content = json_decode((string) file_get_contents($tempDir.'/1_03_0008.json'), true);
            $this->assertSame('success', $content['status']);
        } finally {
            $files = glob($tempDir.'/*.json');
            foreach ($files as $f) {
                @unlink($f);
            }
            @rmdir($tempDir);
        }
    }

    public function test_sync_from_api_handles_timeout_retains_fallback_without_corrupting(): void
    {
        $tempDir = storage_path('app/temp_sync_timeout_json');
        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        // Tulis file snapshot awal yang valid
        $initialData = ['status' => 'success', 'data' => ['result' => [['valid' => true]]]];
        file_put_contents($tempDir.'/1_03_0008.json', json_encode($initialData));

        Http::fake([
            'https://data.bantulkab.go.id/api/indikator/*' => function () {
                throw new ConnectionException('cURL error 28: Operation timed out');
            },
        ]);

        try {
            $service = new RainfallDataService($tempDir);
            $report = $service->syncFromApi(['timeout' => 2, 'delay_ms' => 0]);

            $this->assertSame('FAILED', $report['status']);
            $this->assertSame(22, $report['failed_count']);

            // Pastikan file snapshot awal TIDAK terhapus atau tertimpa data rusak
            $this->assertFileExists($tempDir.'/1_03_0008.json');
            $content = json_decode((string) file_get_contents($tempDir.'/1_03_0008.json'), true);
            $this->assertSame('success', $content['status']);
            $this->assertTrue($content['data']['result'][0]['valid']);
        } finally {
            @unlink($tempDir.'/1_03_0008.json');
            @rmdir($tempDir);
        }
    }

    public function test_sync_from_api_handles_empty_or_invalid_payload_without_overwriting(): void
    {
        $tempDir = storage_path('app/temp_sync_invalid_json');
        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        // Snapshot lama yang valid
        $initialData = ['status' => 'success', 'data' => ['result' => [['valid_snapshot' => true]]]];
        file_put_contents($tempDir.'/1_03_0008.json', json_encode($initialData));

        // API mengembalikan respons rusak atau kosong
        Http::fake([
            'https://data.bantulkab.go.id/api/indikator/*' => Http::response(['status' => 'error', 'message' => 'Empty'], 404),
        ]);

        try {
            $service = new RainfallDataService($tempDir);
            $report = $service->syncFromApi(['timeout' => 2, 'delay_ms' => 0]);

            $this->assertSame('FAILED', $report['status']);
            $this->assertSame(22, $report['failed_count']);

            // File snapshot tidak rusak
            $content = json_decode((string) file_get_contents($tempDir.'/1_03_0008.json'), true);
            $this->assertTrue($content['data']['result'][0]['valid_snapshot']);
        } finally {
            @unlink($tempDir.'/1_03_0008.json');
            @rmdir($tempDir);
        }
    }

    public function test_clear_cache_invalidates_all_keys(): void
    {
        Cache::put('rainfall_annual_summary', ['dummy'], 60);
        Cache::put('rainfall_monthly_summary', ['dummy'], 60);
        Cache::put('rainfall_station_summary', ['dummy'], 60);

        app(RainfallDataService::class)->clearCache();

        $this->assertFalse(Cache::has('rainfall_annual_summary'));
        $this->assertFalse(Cache::has('rainfall_monthly_summary'));
        $this->assertFalse(Cache::has('rainfall_station_summary'));
    }
}
