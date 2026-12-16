<?php

namespace Tests\Feature;

use App\Services\RainfallDataService;
use App\Services\RainfallInterpolationService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Test Suite Tahap 3: Dataset Update Automation & Quality Gate
 */
class DatasetUpdateAutomationTest extends TestCase
{
    protected string $tempDir;

    /** @var array<string, string> */
    protected array $geoFileBackups = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempDir = storage_path('app/temp_automation_test_'.uniqid('', true));
        if (! is_dir($this->tempDir)) {
            mkdir($this->tempDir, 0755, true);
        }

        // Isolasi berkas GeoJSON/estimasi IDW yang ditulis selama test.
        $geospatialDir = storage_path('app/geospatial');
        foreach (array_merge(
            glob($geospatialDir.'/rainfall_kalurahan*.geojson') ?: [],
            glob($geospatialDir.'/rainfall_area_estimates*.json') ?: []
        ) as $path) {
            $this->geoFileBackups[$path] = (string) file_get_contents($path);
        }
    }

    protected function tearDown(): void
    {
        $geospatialDir = storage_path('app/geospatial');
        $current = array_merge(
            glob($geospatialDir.'/rainfall_kalurahan*.geojson') ?: [],
            glob($geospatialDir.'/rainfall_area_estimates*.json') ?: []
        );
        foreach ($current as $path) {
            if (! array_key_exists($path, $this->geoFileBackups)) {
                @unlink($path);
            }
        }
        foreach ($this->geoFileBackups as $path => $content) {
            file_put_contents($path, $content);
        }

        if (is_dir($this->tempDir)) {
            foreach (glob($this->tempDir.'/*') ?: [] as $f) {
                if (is_file($f)) {
                    @unlink($f);
                }
            }
            @rmdir($this->tempDir);
        }
        parent::tearDown();
    }

    /**
     * Skenario 1: Quality Gate menerima payload yang valid dan lengkap.
     */
    public function test_quality_gate_menerima_payload_valid_dan_lengkap(): void
    {
        $service = new RainfallDataService($this->tempDir);

        $validPayload = [
            'status' => 'success',
            'data' => [
                'result' => [
                    [
                        'id_data' => '1.03.0008',
                        'nama_data' => 'Jumlah curah hujan di stasiun pemantau Ringinharjo menurut bulan',
                        'data_type' => 'indikator',
                        'data_unit' => 'Mm',
                        'value' => [
                            ['year' => '2021', 'value' => '1.537,00', 'status' => 'tetap'],
                            ['year' => '2022', 'value' => '2.878,00', 'status' => 'tetap'],
                            ['year' => '2023', 'value' => ' n/a ', 'status' => 'tidakada'],
                        ],
                    ],
                ],
            ],
        ];

        $check = $service->validateQualityGate($validPayload);
        $this->assertTrue($check['passed']);
        $this->assertNull($check['reason']);
        $this->assertSame(3, $check['record_count']);
    }

    /**
     * Skenario 2: Quality Gate menolak payload jika kolom wajib hilang.
     */
    public function test_quality_gate_menolak_payload_jika_kolom_wajib_hilang(): void
    {
        $service = new RainfallDataService($this->tempDir);

        // Kolom 'data_unit' dihilangkan
        $invalidPayload = [
            'status' => 'success',
            'data' => [
                'result' => [
                    [
                        'id_data' => '1.03.0008',
                        'nama_data' => 'Stasiun Ringinharjo',
                        'data_type' => 'indikator',
                        // missing 'data_unit'
                        'value' => [
                            ['year' => '2021', 'value' => '1.500,00', 'status' => 'tetap'],
                        ],
                    ],
                ],
            ],
        ];

        $check = $service->validateQualityGate($invalidPayload);
        $this->assertFalse($check['passed']);
        $this->assertStringContainsString('Kolom wajib', $check['reason']);
    }

    /**
     * Skenario 3: Quality Gate menolak nilai curah hujan negatif.
     */
    public function test_quality_gate_menolak_nilai_curah_hujan_negatif(): void
    {
        $service = new RainfallDataService($this->tempDir);

        $negativePayload = [
            'status' => 'success',
            'data' => [
                'result' => [
                    [
                        'id_data' => '1.03.0008',
                        'nama_data' => 'Stasiun Ringinharjo',
                        'data_type' => 'indikator',
                        'data_unit' => 'Mm',
                        'value' => [
                            ['year' => '2021', 'value' => '-250,50', 'status' => 'tetap'],
                        ],
                    ],
                ],
            ],
        ];

        $check = $service->validateQualityGate($negativePayload);
        $this->assertFalse($check['passed']);
        $this->assertStringContainsString('tidak boleh negatif', $check['reason']);
    }

    /**
     * Skenario 4: Quality Gate menolak nilai yang melampaui batas kewajaran meteorologis.
     */
    public function test_quality_gate_menolak_nilai_curah_hujan_melebihi_ambang_batas(): void
    {
        $service = new RainfallDataService($this->tempDir);

        $excessivePayload = [
            'status' => 'success',
            'data' => [
                'result' => [
                    [
                        'id_data' => '1.03.0008',
                        'nama_data' => 'Stasiun Ringinharjo',
                        'data_type' => 'indikator',
                        'data_unit' => 'Mm',
                        'value' => [
                            ['year' => '2021', 'value' => '99.999,00', 'status' => 'tetap'],
                        ],
                    ],
                ],
            ],
        ];

        $check = $service->validateQualityGate($excessivePayload);
        $this->assertFalse($check['passed']);
        $this->assertStringContainsString('melampaui batas kewajaran', $check['reason']);
    }

    /**
     * Skenario 5: Quality Gate menolak duplikasi tahun dalam satu indikator.
     */
    public function test_quality_gate_menolak_duplikasi_tahun_dalam_indikator_yang_sama(): void
    {
        $service = new RainfallDataService($this->tempDir);

        $duplicatePayload = [
            'status' => 'success',
            'data' => [
                'result' => [
                    [
                        'id_data' => '1.03.0008',
                        'nama_data' => 'Stasiun Ringinharjo',
                        'data_type' => 'indikator',
                        'data_unit' => 'Mm',
                        'value' => [
                            ['year' => '2021', 'value' => '1.500,00', 'status' => 'tetap'],
                            ['year' => '2021', 'value' => '1.600,00', 'status' => 'tetap'], // Duplikat
                        ],
                    ],
                ],
            ],
        ];

        $check = $service->validateQualityGate($duplicatePayload);
        $this->assertFalse($check['passed']);
        $this->assertStringContainsString('duplikasi tahun', $check['reason']);
    }

    /**
     * Skenario 6: Quality Gate menolak penurunan jumlah observasi drastis dibanding snapshot lama.
     */
    public function test_quality_gate_menolak_penurunan_drastis_jumlah_observasi(): void
    {
        $existingFile = $this->tempDir.'/old_snapshot.json';
        $oldData = [
            'status' => 'success',
            'data' => [
                'result' => [
                    [
                        'id_data' => '1.03.0008',
                        'nama_data' => 'Stasiun Ringinharjo',
                        'data_type' => 'indikator',
                        'data_unit' => 'Mm',
                        'value' => [
                            ['year' => '2021', 'value' => '1.000,00', 'status' => 'tetap'],
                            ['year' => '2022', 'value' => '2.000,00', 'status' => 'tetap'],
                            ['year' => '2023', 'value' => '1.500,00', 'status' => 'tetap'],
                            ['year' => '2024', 'value' => '1.800,00', 'status' => 'tetap'],
                            ['year' => '2025', 'value' => '2.100,00', 'status' => 'tetap'],
                        ],
                    ],
                ],
            ],
        ];
        file_put_contents($existingFile, json_encode($oldData));

        $service = new RainfallDataService($this->tempDir);

        // Payload baru tiba-tiba hanya menyisakan 1 observasi (penurunan 80%)
        $droppedPayload = [
            'status' => 'success',
            'data' => [
                'result' => [
                    [
                        'id_data' => '1.03.0008',
                        'nama_data' => 'Stasiun Ringinharjo',
                        'data_type' => 'indikator',
                        'data_unit' => 'Mm',
                        'value' => [
                            ['year' => '2021', 'value' => '1.000,00', 'status' => 'tetap'],
                        ],
                    ],
                ],
            ],
        ];

        $check = $service->validateQualityGate($droppedPayload, $existingFile);
        $this->assertFalse($check['passed']);
        $this->assertStringContainsString('Penurunan jumlah observasi tidak wajar', $check['reason']);
    }

    /**
     * Skenario 7: Sync command mempertahankan snapshot lama jika payload baru ditolak Quality Gate.
     */
    public function test_sync_command_mempertahankan_snapshot_lama_ketika_quality_gate_gagal(): void
    {
        $targetFile = $this->tempDir.'/1_03_0008.json';
        $oldValidContent = [
            'status' => 'success',
            'data' => [
                'result' => [
                    [
                        'id_data' => '1.03.0008',
                        'nama_data' => 'Ringinharjo',
                        'data_type' => 'indikator',
                        'data_unit' => 'Mm',
                        'value' => [
                            ['year' => '2021', 'value' => '1.500,00', 'status' => 'tetap'],
                        ],
                    ],
                ],
            ],
        ];
        file_put_contents($targetFile, json_encode($oldValidContent));

        // Mock API mengembalikan nilai negatif (Quality Gate ditolak)
        Http::fake([
            'https://data.bantulkab.go.id/api/indikator/*' => Http::response([
                'status' => 'success',
                'data' => [
                    'result' => [
                        [
                            'id_data' => '1.03.0008',
                            'nama_data' => 'Ringinharjo',
                            'data_type' => 'indikator',
                            'data_unit' => 'Mm',
                            'value' => [
                                ['year' => '2021', 'value' => '-999,00', 'status' => 'tetap'],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $service = new RainfallDataService($this->tempDir);
        $report = $service->syncFromApi(['timeout' => 2, 'delay_ms' => 0]);

        // Harus gagal dan mempertahankan file lama
        $this->assertSame('FAILED', $report['status']);
        $currentFileContent = json_decode((string) file_get_contents($targetFile), true);
        $this->assertSame('1.500,00', $currentFileContent['data']['result'][0]['value'][0]['value']);
    }

    /**
     * Skenario 8: Command bantul:interpolate-rainfall berhasil menghasilkan estimasi IDW dengan metadata transparansi.
     */
    public function test_command_interpolasi_menghasilkan_estimasi_idw_dengan_metadata_transparansi(): void
    {
        $exitCode = Artisan::call('bantul:interpolate-rainfall', ['--year' => 2023]);
        $this->assertSame(0, $exitCode);

        $estimatesFile = storage_path('app/geospatial/rainfall_area_estimates.json');
        $this->assertFileExists($estimatesFile);

        $estimates = json_decode((string) file_get_contents($estimatesFile), true);
        $this->assertIsArray($estimates);
        $this->assertNotEmpty($estimates);

        // Periksa sampel record
        $sample = $estimates[0];
        $this->assertSame('ESTIMASI_SPASIAL_TIDAK_RESMI', $sample['status_estimasi']);
        $this->assertSame('IDW_POWER_2_TITIK_REPRESENTATIF', $sample['metode_estimasi']);
        $this->assertArrayHasKey('disclaimer', $sample);
        $this->assertArrayHasKey('generated_at', $sample);
        $this->assertArrayHasKey('curah_hujan_estimasi_mm', $sample);
        $this->assertArrayHasKey('jarak_stasiun_terdekat_km', $sample);

        // Periksa layer spasial GeoJSON
        $geoJsonFile = storage_path('app/geospatial/rainfall_kalurahan.geojson');
        $this->assertFileExists($geoJsonFile);

        $geoJson = json_decode((string) file_get_contents($geoJsonFile), true);
        $this->assertSame('FeatureCollection', $geoJson['type']);
        $this->assertCount(75, $geoJson['features']);

        $firstFeatureProps = $geoJson['features'][0]['properties'];
        $this->assertSame('ESTIMASI_SPASIAL_TIDAK_RESMI', $firstFeatureProps['status_data']);
        $this->assertArrayHasKey('curah_hujan_mm', $firstFeatureProps);
        $this->assertArrayHasKey('kategori_curah_hujan', $firstFeatureProps);
        $this->assertArrayHasKey('disclaimer', $firstFeatureProps);
    }

    /**
     * Skenario 9: Interpolasi gagal secara graceful jika observasi stasiun tidak mencukupi (< 3 titik).
     */
    public function test_interpolasi_gagal_secara_graceful_jika_stasiun_kurang_dari_tiga(): void
    {
        $mockRainfall = $this->createMock(RainfallDataService::class);
        // Mengembalikan rekaman kosong sehingga tidak ada stasiun aktif
        $mockRainfall->method('getRainfallRecords')->willReturn([]);

        $service = new RainfallInterpolationService($mockRainfall);
        $res = $service->generateInterpolation(2023);

        $this->assertFalse($res['success']);
        $this->assertStringContainsString('tidak tersedia', $res['message']);
    }

    /**
     * Skenario 10: Scheduler terkonfigurasi secara valid pada routes/console.php.
     */
    public function test_scheduler_terkonfigurasi_secara_valid_di_console_routes(): void
    {
        $schedule = app(Schedule::class);
        $events = $schedule->events();

        $commands = [];
        foreach ($events as $event) {
            $commands[] = $event->command;
        }

        $commandString = implode(' ', $commands);

        // Verifikasi kedua perintah terjadwal terdaftar (interpolasi dijalankan otomatis di dalam bantul:sync-rainfall)
        $this->assertStringContainsString('bantul:sync-rainfall --delay=150', $commandString);
        $this->assertStringNotContainsString('bantul:interpolate-rainfall', $commandString);
        $this->assertStringContainsString('bantul:sync-rainfall --delay=150 --timeout=10 --force', $commandString);

        // Verifikasi semua event memiliki proteksi overlapping
        foreach ($events as $event) {
            $this->assertTrue($event->withoutOverlapping, "Event {$event->command} harus memiliki proteksi withoutOverlapping");
        }
    }
}

