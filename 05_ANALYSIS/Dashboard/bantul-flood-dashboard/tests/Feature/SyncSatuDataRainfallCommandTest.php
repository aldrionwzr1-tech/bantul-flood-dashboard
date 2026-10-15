<?php

namespace Tests\Feature;

use App\Services\RainfallDataService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SyncSatuDataRainfallCommandTest extends TestCase
{
    protected string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempDir = storage_path('app/temp_command_test_json');
        if (! is_dir($this->tempDir)) {
            mkdir($this->tempDir, 0755, true);
        }
        config(['bantul.rainfall_json_dir' => $this->tempDir]);
    }

    protected function tearDown(): void
    {
        app(RainfallDataService::class)->clearCache();
        if (is_dir($this->tempDir)) {
            $files = glob($this->tempDir.'/*.json');
            foreach ($files as $f) {
                @unlink($f);
            }
            @rmdir($this->tempDir);
        }
        parent::tearDown();
    }

    public function test_artisan_sync_rainfall_command_executes_successfully_with_mocked_endpoints(): void
    {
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

        $this->artisan('bantul:sync-rainfall --delay=0 --timeout=5')
            ->expectsOutputToContain('Bantul Flood Intelligence — Sinkronisasi Curah Hujan Historis')
            ->expectsOutputToContain('Total 22')
            ->assertExitCode(0);

        $this->assertFileExists(storage_path('app/rainfall_sync_status.json'));
        $status = json_decode((string) file_get_contents(storage_path('app/rainfall_sync_status.json')), true);
        $this->assertSame('SUCCESS', $status['status']);
        $this->assertSame(22, $status['total_indicators']);
        $this->assertSame(22, $status['synced_count']);
    }

    public function test_artisan_sync_rainfall_command_handles_partial_failure_gracefully(): void
    {
        Http::fake([
            'https://data.bantulkab.go.id/api/indikator/1.03.0008*' => Http::response([
                'status' => 'success',
                'data' => [
                    'count' => 13,
                    'result' => [
                        [
                            'id_data' => '1.03.0008',
                            'data_type' => 'indikator',
                            'value' => [['year' => '2021', 'value' => '1.000,00', 'status' => 'tetap']],
                        ],
                    ],
                ],
            ], 200),
            'https://data.bantulkab.go.id/api/indikator/*' => Http::response(['status' => 'error'], 500),
        ]);

        $this->artisan('bantul:sync-rainfall --delay=0 --timeout=2')
            ->expectsOutputToContain('Perhatian: Terdapat endpoint yang tidak dapat dihubungi')
            ->assertExitCode(0);
    }
}
