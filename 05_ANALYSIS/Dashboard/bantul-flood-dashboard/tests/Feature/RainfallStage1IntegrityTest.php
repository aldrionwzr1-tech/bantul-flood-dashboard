<?php

namespace Tests\Feature;

use App\Services\AppCycleSyncService;
use App\Services\RainfallDataService;
use App\Services\RainfallInterpolationService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class RainfallStage1IntegrityTest extends TestCase
{
    private string $tempGeoDir;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        $this->tempGeoDir = sys_get_temp_dir().'/bantul_stage1_geo_'.uniqid();
        @mkdir($this->tempGeoDir, 0755, true);

        $this->app->singleton(RainfallInterpolationService::class, fn ($app) => new RainfallInterpolationService(
            $app->make(RainfallDataService::class),
            $app->make(\App\Services\RainfallStationService::class),
            $app->make(\App\Services\VulnerableSettlementService::class),
            $this->tempGeoDir
        ));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->tempGeoDir.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->tempGeoDir);
        parent::tearDown();
    }

    public function test_parse_numeric_value_respects_tidakada_status_and_preserves_valid_zero(): void
    {
        $service = app(RainfallDataService::class);

        // Status 'tidakada' harus menjadi null meskipun value mentah adalah '0,00'
        $this->assertNull($service->parseNumericValue('0,00', 'tidakada'));
        $this->assertNull($service->parseNumericValue('0', 'TIDAKADA'));
        $this->assertNull($service->parseNumericValue('0,00', ' tidakada '));

        // Nilai nol yang berstatus 'tetap' harus tetap 0.0 (bukan null)
        $validZero = $service->parseNumericValue('0,00', 'tetap');
        $this->assertSame(0.0, $validZero);
        $this->assertNotNull($validZero);

        $validZeroCapital = $service->parseNumericValue('0,00', 'Tetap');
        $this->assertSame(0.0, $validZeroCapital);

        // Nilai positif tetap dikonversi dengan benar
        $this->assertSame(1537.0, $service->parseNumericValue('1.537,00', 'tetap'));

        // Placeholder non-numerik tetap null meskipun status tetap
        $this->assertNull($service->parseNumericValue('n/a', 'tetap'));
        $this->assertNull($service->parseNumericValue('-', 'tetap'));
    }

    public function test_parse_payload_to_db_records_maps_tidakada_zero_to_null(): void
    {
        $service = app(RainfallDataService::class);

        $payload = [
            'status' => 'success',
            'data' => [
                'count' => 1,
                'result' => [
                    [
                        'id_data' => '9.29.0002',
                        'nama_data' => 'Jumlah Curah Hujan di Pos Hujan BPP Bambanglipuro menurut bulan',
                        'data_type' => 'indikator',
                        'data_unit' => 'mm',
                        'value' => [
                            ['year' => '2023', 'value' => '0,00', 'status' => 'tidakada'],
                            ['year' => '2024', 'value' => '1.250,50', 'status' => 'tetap'],
                        ],
                    ],
                    [
                        'id_data' => '9.29.0002.007',
                        'nama_data' => 'Juli',
                        'data_type' => 'variabel',
                        'data_unit' => 'mm',
                        'value' => [
                            ['year' => '2024', 'value' => '0,00', 'status' => 'tetap'],
                            ['year' => '2023', 'value' => 'n/a', 'status' => 'tidakada'],
                        ],
                    ],
                ],
            ],
        ];

        $records = $service->parsePayloadToDbRecords($payload);
        $this->assertCount(4, $records);

        // 2023 tahunan: value '0,00' dengan status 'tidakada' -> curah_hujan_mm HARUS null
        $this->assertNull($records[0]['curah_hujan_mm']);
        $this->assertSame('0,00', $records[0]['value_raw']);
        $this->assertSame('tidakada', $records[0]['status_data']);

        // 2024 tahunan: positif -> 1250.5
        $this->assertSame(1250.5, $records[1]['curah_hujan_mm']);

        // Juli 2024: value '0,00' dengan status 'tetap' -> curah_hujan_mm HARUS 0.0
        $this->assertSame(0.0, $records[2]['curah_hujan_mm']);
        $this->assertSame('tetap', $records[2]['status_data']);

        // Juli 2023: n/a -> null
        $this->assertNull($records[3]['curah_hujan_mm']);
    }

    public function test_dashboard_api_preserves_null_and_valid_zeros_end_to_end(): void
    {
        $response = $this->getJson('/api/dashboard');
        $response->assertOk();

        $payload = $response->json();
        $records = $payload['sources']['rainfallRecords'] ?? [];
        $this->assertCount(1430, $records);

        $nullCount = 0;
        $zeroCount = 0;
        $positiveCount = 0;
        $tidakadaNonNullCount = 0;

        foreach ($records as $r) {
            $val = $r['curah_hujan_mm'];
            $status = strtolower(trim((string) ($r['status_data'] ?? '')));

            if ($status === 'tidakada' && $val !== null) {
                $tidakadaNonNullCount++;
            }

            if ($val === null) {
                $nullCount++;
            } elseif ((float) $val === 0.0) {
                $zeroCount++;
            } elseif ((float) $val > 0.0) {
                $positiveCount++;
            }
        }

        // Tidak boleh ada record berstatus 'tidakada' yang bernilai numerik (termasuk 0.0)
        $this->assertSame(0, $tidakadaNonNullCount);

        // Rekonsiliasi tepat: 366 null (356 NA + 10 '0,00' tidakada), 111 nol valid ('tetap'), 953 positif
        $this->assertSame(366, $nullCount);
        $this->assertSame(111, $zeroCount);
        $this->assertSame(953, $positiveCount);
        $this->assertSame(1430, $nullCount + $zeroCount + $positiveCount);

        // Verifikasi agregasi tahunan 2023 dan 2025 tidak terdilusi oleh 'tidakada'
        $annual = $payload['analytics']['annual'] ?? [];
        $annualByYear = [];
        foreach ($annual as $row) {
            $annualByYear[(string) $row['tahun']] = $row;
        }

        $this->assertEqualsWithDelta(1256.90, (float) $annualByYear['2023']['rata_rata_mm'], 0.05);
        $this->assertEqualsWithDelta(2448.97, (float) $annualByYear['2025']['rata_rata_mm'], 0.05);
    }

    public function test_idw_interpolation_and_fallback_and_on_first_open_have_no_regression(): void
    {
        // 1. Verifikasi IDW interpolation tetap valid untuk 75 kalurahan & 17 kapanewon pada tahun target (2025)
        $interpolationService = app(RainfallInterpolationService::class);
        $interpolationService->generateInterpolation(2025);
        $estimates = app(RainfallDataService::class)->getAreaRainfallEstimates();
        $this->assertNotEmpty($estimates);
        $estimates2025 = array_filter($estimates, static fn (array $e): bool => (int) ($e['tahun'] ?? 0) === 2025);
        $kalEstimates = array_filter($estimates2025, static fn (array $e): bool => ($e['tingkat_wilayah'] ?? '') === 'KALURAHAN');
        $kapEstimates = array_filter($estimates2025, static fn (array $e): bool => ($e['tingkat_wilayah'] ?? '') === 'KAPANEWON');
        $this->assertCount(75, $kalEstimates);
        $this->assertCount(17, $kapEstimates);

        // Uji kalkulasi IDW langsung (tidak regresi)
        $idw = $interpolationService->calculateIdw(110.35, -7.89, [
            'Stasiun A' => ['lng' => 110.34, 'lat' => -7.85, 'curah_hujan_mm' => 2000.0],
            'Stasiun B' => ['lng' => 110.38, 'lat' => -7.91, 'curah_hujan_mm' => 2400.0],
        ]);
        $this->assertGreaterThan(2000.0, $idw['estimate_mm']);
        $this->assertLessThan(2400.0, $idw['estimate_mm']);

        // 2. Verifikasi fallback JSON lokal masih bekerja independen dan menjaga status tidakada = null
        $customService = new RainfallDataService(storage_path('app/rainfall_api_json'));
        $fallbackRecords = $customService->getRainfallRecords(true);
        $this->assertCount(1430, $fallbackRecords);

        // 3. Verifikasi on-first-open sync cycle contract tetap utuh
        $stateFile = storage_path('app/test_stage1_sync_state.json');
        if (File::exists($stateFile)) {
            File::delete($stateFile);
        }
        try {
            $cycleService = new AppCycleSyncService($stateFile, 300);
            $cycleService->setAsyncMode(false);
            $cycleState = $cycleService->getCycleState();
            $this->assertSame('IDLE', $cycleState['status']);
            $this->assertTrue($cycleService->shouldTriggerSync());
        } finally {
            if (File::exists($stateFile)) {
                File::delete($stateFile);
            }
        }
    }
}
