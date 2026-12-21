<?php

namespace Tests\Feature;

use App\Models\ApiSyncLog;
use App\Models\FactCurahHujan;
use App\Services\RainfallDataService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * ApiSyncDatabaseIntegrationTest
 *
 * Menguji integrasi sinkronisasi API Satu Data dengan database (PostgreSQL / SQLite) dan PostGIS:
 * 1. Alur sukses: Fetch API -> Validasi -> Simpan DB transaksi -> Perbarui Snapshot -> Catat ApiSyncLog.
 * 2. Proteksi kegagalan validasi: Data gagal validasi tidak merusak DB maupun snapshot.
 * 3. Proteksi kegagalan DB: Jika penyimpanan DB gagal, snapshot JSON tidak diperbarui.
 * 4. Idepotensi: Sinkronisasi berulang tidak menghasilkan duplikasi record.
 * 5. Pencatatan log lengkap (waktu, status, jumlah data, pesan kegagalan, fallback_used).
 * 6. Kompatibilitas endpoint dashboard dan layer geospasial.
 */
class ApiSyncDatabaseIntegrationTest extends TestCase
{
    protected string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        $this->tempDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'bantul_test_sync_'.uniqid();
        if (! is_dir($this->tempDir)) {
            mkdir($this->tempDir, 0777, true);
        }
    }

    protected function tearDown(): void
    {
        if (is_dir($this->tempDir)) {
            $files = glob($this->tempDir.DIRECTORY_SEPARATOR.'*');
            foreach ($files as $f) {
                if (is_file($f)) {
                    @unlink($f);
                }
            }
            @rmdir($this->tempDir);
        }

        // Pulihkan kondisi awal fact_curah_hujan setelah pengujian sinkronisasi API
        $this->artisan('bantul:import-rainfall');

        parent::tearDown();
    }

    protected function getSamplePayload(string $idData = '1.03.0008', int $year = 2024, string $value = '2.500,00'): array
    {
        return [
            'status' => 'success',
            'message' => 'Data detail retrieved successfully',
            'data' => [
                'count' => 1,
                'result' => [
                    [
                        'id_data' => $idData,
                        'nama_data' => 'Jumlah curah hujan di stasiun pemantau Ringinharjo menurut bulan',
                        'data_type' => 'indikator',
                        'data_unit' => 'Mm',
                        'value' => [
                            ['year' => (string) $year, 'value' => $value, 'status' => 'tetap'],
                        ],
                    ],
                ],
            ],
        ];
    }

    // ─────────────────────────────────────────────────────────────────────
    // 1. Alur Lengkap Sinkronisasi Sukses
    // ─────────────────────────────────────────────────────────────────────

    public function test_sync_success_updates_database_then_snapshot_then_logs(): void
    {
        $idData = '1.03.0008';
        $payload = $this->getSamplePayload($idData, 2024, '2.750,50');

        Http::fake([
            'https://data.bantulkab.go.id/api/indikator/*' => Http::response($payload, 200),
        ]);

        $service = new RainfallDataService($this->tempDir);
        $report = $service->syncFromApi(['timeout' => 5, 'delay_ms' => 0]);

        // Verifikasi hasil sinkronisasi
        $this->assertSame('SUCCESS', $report['status']);
        $this->assertGreaterThanOrEqual(1, $report['synced_count']);

        // 1. Database terupdate melalui transaksi
        $dbRow = FactCurahHujan::where('id_data', $idData)
            ->where('tahun', 2024)
            ->where('bulan', 0)
            ->first();

        $this->assertNotNull($dbRow, 'Record harus tersimpan di tabel fact_curah_hujan.');
        $this->assertEqualsWithDelta(2750.5, (float) $dbRow->curah_hujan_mm, 0.01);
        $this->assertSame('TAHUNAN', $dbRow->jenis_periode);

        // 2. Snapshot JSON terupdate pada direktori lokal
        $snapshotFile = $this->tempDir.DIRECTORY_SEPARATOR.'1_03_0008.json';
        $this->assertFileExists($snapshotFile, 'Snapshot JSON harus tersimpan setelah DB sukses.');
        $savedJson = json_decode((string) file_get_contents($snapshotFile), true);
        $this->assertSame('success', $savedJson['status']);

        // 3. Log tercatat di tabel api_sync_logs
        $log = ApiSyncLog::where('id_data', $idData)
            ->orderBy('id', 'desc')
            ->first();

        $this->assertNotNull($log, 'Log sinkronisasi harus tercatat di tabel api_sync_logs.');
        $this->assertSame('SUCCESS', $log->sync_status);
        $this->assertSame(200, $log->http_status);
        $this->assertFalse($log->fallback_used);
        $this->assertGreaterThan(0, $log->record_count);
        $this->assertNotNull($log->executed_at);
    }

    // ─────────────────────────────────────────────────────────────────────
    // 2. Proteksi Validasi Kualitas (Data Tidak Valid Ditolak)
    // ─────────────────────────────────────────────────────────────────────

    public function test_quality_gate_rejection_prevents_db_and_snapshot_modification(): void
    {
        $idData = '1.03.0008';
        $snapshotFile = $this->tempDir.DIRECTORY_SEPARATOR.'1_03_0008.json';

        // Siapkan snapshot awal yang valid
        $initialSnapshot = $this->getSamplePayload($idData, 2023, '1.111,00');
        file_put_contents($snapshotFile, json_encode($initialSnapshot));

        // Simpan data awal di DB
        FactCurahHujan::updateOrCreate(
            ['id_data' => $idData, 'tahun' => 2023, 'bulan' => 0],
            ['nama_indikator' => 'Initial Indicator', 'curah_hujan_mm' => 1111.0, 'jenis_periode' => 'TAHUNAN']
        );

        // Simulasi API mengembalikan payload tidak valid (status error, data kosong)
        Http::fake([
            'https://data.bantulkab.go.id/api/indikator/*' => Http::response(['status' => 'error', 'data' => []], 200),
        ]);

        $service = new RainfallDataService($this->tempDir);
        $report = $service->syncFromApi(['timeout' => 5, 'delay_ms' => 0]);

        $this->assertSame('FAILED', $report['status']);

        // 1. Data lama di database tetap utuh
        $dbRow = FactCurahHujan::where('id_data', $idData)->where('tahun', 2023)->first();
        $this->assertNotNull($dbRow);
        $this->assertEqualsWithDelta(1111.0, (float) $dbRow->curah_hujan_mm, 0.01);

        // 2. Snapshot JSON lama tidak tertimpa
        $currentSnapshot = json_decode((string) file_get_contents($snapshotFile), true);
        $this->assertSame('success', $currentSnapshot['status']);
        $this->assertSame('1.111,00', $currentSnapshot['data']['result'][0]['value'][0]['value']);

        // 3. Log mencatat penolakan kualitas
        $log = ApiSyncLog::where('id_data', $idData)->orderBy('id', 'desc')->first();
        $this->assertNotNull($log);
        $this->assertSame('QUALITY_GATE_REJECTED', $log->sync_status);
        $this->assertTrue($log->fallback_used);
        $this->assertNotNull($log->error_message);
    }

    // ─────────────────────────────────────────────────────────────────────
    // 3. Proteksi Kegagalan Database (Snapshot Tidak Tertimpa jika DB Gagal)
    // ─────────────────────────────────────────────────────────────────────

    public function test_db_failure_prevents_snapshot_update_and_logs_error(): void
    {
        $idData = '1.03.0008';
        $snapshotFile = $this->tempDir.DIRECTORY_SEPARATOR.'1_03_0008.json';

        // Siapkan snapshot awal
        $initialSnapshot = $this->getSamplePayload($idData, 2022, '999,00');
        file_put_contents($snapshotFile, json_encode($initialSnapshot));

        // Mock payload API baru yang valid
        $newPayload = $this->getSamplePayload($idData, 2024, '3.333,00');
        Http::fake([
            'https://data.bantulkab.go.id/api/indikator/*' => Http::response($newPayload, 200),
        ]);

        // Simulasikan kegagalan database saat DB::transaction melalui drop temporary schema atau mock
        // Gunakan subclass yang mensimulasikan kegagalan transaksi DB
        $failingService = new class($this->tempDir) extends RainfallDataService {
            public function parsePayloadToDbRecords(array $json): array
            {
                // Kembalikan record yang melanggar tipe data / memicu exception DB
                throw new \RuntimeException('Simulasi kegagalan koneksi database PostgreSQL saat transaksi.');
            }
        };

        $report = $failingService->syncFromApi(['timeout' => 5, 'delay_ms' => 0]);

        $this->assertSame('FAILED', $report['status']);

        // 1. Snapshot JSON lama TIDAK tertimpa
        $currentSnapshot = json_decode((string) file_get_contents($snapshotFile), true);
        $this->assertSame('999,00', $currentSnapshot['data']['result'][0]['value'][0]['value']);

        // 2. Log mencatat kegagalan DB
        $log = ApiSyncLog::where('id_data', $idData)->orderBy('id', 'desc')->first();
        $this->assertNotNull($log);
        $this->assertSame('DB_WRITE_FAILED', $log->sync_status);
        $this->assertStringContainsString('Penyimpanan database gagal', $log->error_message);
        $this->assertTrue($log->fallback_used);
    }

    // ─────────────────────────────────────────────────────────────────────
    // 4. Idepotensi (Upsert Mencegah Duplikasi)
    // ─────────────────────────────────────────────────────────────────────

    public function test_repeated_sync_does_not_create_duplicates(): void
    {
        $idData = '1.03.0008';
        $payload = $this->getSamplePayload($idData, 2024, '2.000,00');

        Http::fake([
            'https://data.bantulkab.go.id/api/indikator/*' => Http::response($payload, 200),
        ]);

        $service = new RainfallDataService($this->tempDir);

        // Eksekusi sinkronisasi pertama
        $service->syncFromApi(['timeout' => 5, 'delay_ms' => 0]);
        $countAfterFirst = FactCurahHujan::where('id_data', $idData)->where('tahun', 2024)->count();
        $this->assertSame(1, $countAfterFirst);

        // Eksekusi sinkronisasi kedua dengan data yang sama
        $service->syncFromApi(['timeout' => 5, 'delay_ms' => 0]);
        $countAfterSecond = FactCurahHujan::where('id_data', $idData)->where('tahun', 2024)->count();
        $this->assertSame(1, $countAfterSecond, 'Jumlah record tidak boleh bertambah saat sinkronisasi ulang (idempoten).');
    }

    // ─────────────────────────────────────────────────────────────────────
    // 5. Kompatibilitas Endpoint Dashboard & Layer Geospasial
    // ─────────────────────────────────────────────────────────────────────

    public function test_dashboard_endpoint_remains_fully_compatible(): void
    {
        $response = $this->getJson('/api/dashboard');
        $response->assertStatus(200);

        $json = $response->json();
        $this->assertArrayHasKey('sources', $json);
        $this->assertArrayHasKey('geospatial', $json);
        $this->assertArrayHasKey('analytics', $json);
        $this->assertArrayHasKey('meta', $json);

        // Metadata transparansi sumber data
        $sources = $json['meta']['sources'] ?? [];
        $this->assertArrayHasKey('rainfall', $sources);
        $this->assertArrayHasKey('risk', $sources);
        $this->assertArrayHasKey('settlement', $sources);
        $this->assertArrayHasKey('stations', $sources);
    }

    public function test_geospatial_layer_endpoints_remain_fully_compatible(): void
    {
        $layers = ['risk', 'settlement', 'stations'];

        foreach ($layers as $layer) {
            $response = $this->get("/api/geospatial/layers/{$layer}");
            $response->assertStatus(200);
            $this->assertStringContainsString('application/geo+json', $response->headers->get('Content-Type'));

            $geoJson = json_decode($response->getContent(), true);
            $this->assertIsArray($geoJson);
            $this->assertSame('FeatureCollection', $geoJson['type']);
            $this->assertNotEmpty($geoJson['features']);
        }

        // Layer IDW tidak lagi diekspos oleh API internal.
        $this->get('/api/geospatial/layers/rainfall')->assertStatus(404);
    }
}

