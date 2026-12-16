<?php

namespace Tests\Feature;

use App\Models\FactCurahHujanInterpolasi;
use App\Services\RainfallDataService;
use App\Services\RainfallInterpolationService;
use App\Services\RainfallStationService;
use App\Services\VulnerableSettlementService;
use Mockery;
use Tests\TestCase;

class RainfallInterpolationPartialGuardTest extends TestCase
{

    /** @var array<string, string> path asli => path backup di disk */
    private array $fileBackups = [];

    private string $backupDir;

    protected function setUp(): void
    {
        parent::setUp();

        // Backup ke disk (bukan memori) agar suite tidak kehabisan memory_limit.
        $this->backupDir = sys_get_temp_dir().'/bantul_guard_backup_'.uniqid();
        @mkdir($this->backupDir, 0755, true);

        $dir = storage_path('app/geospatial');
        foreach (array_merge(
            glob($dir.'/rainfall_area_estimates*.json') ?: [],
            glob($dir.'/rainfall_kalurahan*.geojson') ?: []
        ) as $path) {
            $backup = $this->backupDir.'/'.md5($path);
            if (@copy($path, $backup)) {
                $this->fileBackups[$path] = $backup;
            }
        }
    }

    protected function tearDown(): void
    {
        $dir = storage_path('app/geospatial');

        // Hapus berkas per-tahun yang baru dibuat selama test.
        foreach (array_merge(
            glob($dir.'/rainfall_area_estimates*.json') ?: [],
            glob($dir.'/rainfall_kalurahan*.geojson') ?: []
        ) as $path) {
            if (! array_key_exists($path, $this->fileBackups)) {
                @unlink($path);
            }
        }

        // Pulihkan berkas yang sudah ada sebelumnya dari disk.
        foreach ($this->fileBackups as $path => $backup) {
            @copy($backup, $path);
            @unlink($backup);
        }
        @rmdir($this->backupDir);

        Mockery::close();
        parent::tearDown();
    }

    private function makeStationsAndGeoMocks(RainfallDataService $rainfallMock): RainfallInterpolationService
    {
        $stationMock = Mockery::mock(RainfallStationService::class);
        $stationMock->shouldReceive('getStationsTabular')->andReturn([
            ['nama_stasiun' => 'Stasiun Gedongan', 'longitude' => 110.29, 'latitude' => -7.90],
            ['nama_stasiun' => 'Stasiun Nyemengan', 'longitude' => 110.33, 'latitude' => -7.83],
            ['nama_stasiun' => 'Stasiun Pundong', 'longitude' => 110.34, 'latitude' => -7.95],
            ['nama_stasiun' => 'Stasiun Barongan', 'longitude' => 110.36, 'latitude' => -7.89],
        ]);

        $settlementMock = Mockery::mock(VulnerableSettlementService::class);
        $settlementMock->shouldReceive('getKalurahanGeoJson')->andReturn([
            'type' => 'FeatureCollection',
            'features' => [
                [
                    'type' => 'Feature',
                    'properties' => ['wilayah' => 'Bantul', 'kecamatan' => 'Bantul'],
                    'geometry' => ['type' => 'Polygon', 'coordinates' => [[[110.32, -7.88], [110.34, -7.88], [110.34, -7.90], [110.32, -7.90], [110.32, -7.88]]]],
                ],
            ],
        ]);
        $settlementMock->shouldReceive('getKapanewonGeoJson')->andReturn([
            'type' => 'FeatureCollection',
            'features' => [
                [
                    'type' => 'Feature',
                    'properties' => ['wilayah' => 'Bantul'],
                    'geometry' => ['type' => 'Polygon', 'coordinates' => [[[110.32, -7.88], [110.34, -7.88], [110.34, -7.90], [110.32, -7.90], [110.32, -7.88]]]],
                ],
            ],
        ]);

        return new RainfallInterpolationService($rainfallMock, $stationMock, $settlementMock);
    }

    private function buildFullYearRecords(int $year, float $monthlyVal = 150.0, bool $includeZeroMonth = false): array
    {
        $stations = [
            ['id' => '1.03.0015', 'name' => 'Stasiun Gedongan'],
            ['id' => '1.03.0009', 'name' => 'Stasiun Nyemengan'],
            ['id' => '1.03.0012', 'name' => 'Stasiun Pundong'],
            ['id' => '1.03.0013', 'name' => 'Stasiun Barongan'],
        ];
        $records = [];
        foreach ($stations as $st) {
            for ($m = 1; $m <= 12; $m++) {
                $val = ($includeZeroMonth && $m === 8) ? 0.0 : $monthlyVal;
                $records[] = [
                    'id_data' => $st['id'],
                    'base_id_data' => $st['id'],
                    'nama_stasiun' => $st['name'],
                    'tahun' => $year,
                    'bulan' => $m,
                    'jenis_periode' => 'BULANAN',
                    'curah_hujan_mm' => $val,
                    'status_data' => 'tetap',
                ];
            }
            $records[] = [
                'id_data' => $st['id'],
                'base_id_data' => $st['id'],
                'nama_stasiun' => $st['name'],
                'tahun' => $year,
                'bulan' => 13,
                'jenis_periode' => 'TAHUNAN',
                'curah_hujan_mm' => $monthlyVal * ($includeZeroMonth ? 11 : 12),
                'status_data' => 'tetap',
            ];
        }

        return $records;
    }

    public function test_partial_2026_does_not_override_full_2025_idw_and_reports_partial_metadata(): void
    {
        FactCurahHujanInterpolasi::query()->delete();
        $records = $this->buildFullYearRecords(2025, 200.0);

        // Tambahkan data 2026 parsial (hanya bulan 1-3 + baris TAHUNAN otomatis API, bulan 4 NULL, bulan 5 tidakada)
        foreach (['1.03.0015', '1.03.0009', '1.03.0012', '1.03.0013'] as $stId) {
            for ($m = 1; $m <= 3; $m++) {
                $records[] = [
                    'id_data' => $stId,
                    'base_id_data' => $stId,
                    'tahun' => 2026,
                    'bulan' => $m,
                    'jenis_periode' => 'BULANAN',
                    'curah_hujan_mm' => 120.0,
                    'status_data' => 'sementara',
                ];
            }
            $records[] = ['id_data' => $stId, 'base_id_data' => $stId, 'tahun' => 2026, 'bulan' => 4, 'jenis_periode' => 'BULANAN', 'curah_hujan_mm' => null, 'status_data' => 'tetap'];
            $records[] = ['id_data' => $stId, 'base_id_data' => $stId, 'tahun' => 2026, 'bulan' => 5, 'jenis_periode' => 'BULANAN', 'curah_hujan_mm' => 0.0, 'status_data' => 'tidakada'];
            $records[] = ['id_data' => $stId, 'base_id_data' => $stId, 'tahun' => 2026, 'bulan' => 13, 'jenis_periode' => 'TAHUNAN', 'curah_hujan_mm' => 360.0, 'status_data' => 'sementara'];
        }

        $realRainfall = app(RainfallDataService::class);
        $rainfallMock = Mockery::mock(RainfallDataService::class)->makePartial();
        $rainfallMock->shouldReceive('getRainfallRecords')->andReturn($records);
        $rainfallMock->shouldReceive('getSpatialStationRegistry')->andReturn($realRainfall->getSpatialStationRegistry());
        $rainfallMock->shouldReceive('resolveIndicatorIdentity')->andReturnUsing(fn ($id, $n) => $realRainfall->resolveIndicatorIdentity($id, $n));

        $service = $this->makeStationsAndGeoMocks($rainfallMock);
        $res = $service->generateInterpolation();

        $this->assertTrue($res['success']);
        $this->assertSame(2025, $res['year']);
        $this->assertSame('FULL', $res['year_completeness']);
        $this->assertFalse($res['is_partial']);
        $this->assertSame(2026, $res['partial_year']);
        $this->assertSame('PARTIAL', $res['partial_status']);

        $this->assertSame(2, FactCurahHujanInterpolasi::where('tahun', 2025)->count());
        $this->assertSame(0, FactCurahHujanInterpolasi::where('tahun', 2026)->count());
    }

    public function test_full_12_month_2026_including_valid_zero_becomes_latest_idw_without_duplicates(): void
    {
        FactCurahHujanInterpolasi::query()->delete();
        $records = array_merge(
            $this->buildFullYearRecords(2025, 180.0),
            $this->buildFullYearRecords(2026, 210.0, true)
        );

        $realRainfall = app(RainfallDataService::class);
        $rainfallMock = Mockery::mock(RainfallDataService::class)->makePartial();
        $rainfallMock->shouldReceive('getRainfallRecords')->andReturn($records);
        $rainfallMock->shouldReceive('getSpatialStationRegistry')->andReturn($realRainfall->getSpatialStationRegistry());
        $rainfallMock->shouldReceive('resolveIndicatorIdentity')->andReturnUsing(fn ($id, $n) => $realRainfall->resolveIndicatorIdentity($id, $n));

        $service = $this->makeStationsAndGeoMocks($rainfallMock);

        // Jalankan dua kali untuk verifikasi tidak ada duplikasi
        $res1 = $service->generateInterpolation();
        $res2 = $service->generateInterpolation();

        $this->assertTrue($res1['success']);
        $this->assertSame(2026, $res1['year']);
        $this->assertSame('FULL', $res1['year_completeness']);
        $this->assertFalse($res1['is_partial']);
        $this->assertNull($res1['partial_year']);
        $this->assertSame(2, FactCurahHujanInterpolasi::where('tahun', 2026)->count());
        $this->assertSame(2, $res2['kalurahan_count'] + $res2['kapanewon_count']);
        $this->assertSame(2, FactCurahHujanInterpolasi::where('tahun', 2026)->count());
    }

    public function test_fewer_than_three_valid_stations_aborts_interpolation(): void
    {
        FactCurahHujanInterpolasi::query()->delete();
        $records = [];
        foreach (['1.03.0015', '1.03.0009'] as $stId) {
            for ($m = 1; $m <= 12; $m++) {
                $records[] = [
                    'id_data' => $stId,
                    'base_id_data' => $stId,
                    'tahun' => 2026,
                    'bulan' => $m,
                    'jenis_periode' => 'BULANAN',
                    'curah_hujan_mm' => 100.0,
                    'status_data' => 'tetap',
                ];
            }
        }

        $realRainfall = app(RainfallDataService::class);
        $rainfallMock = Mockery::mock(RainfallDataService::class)->makePartial();
        $rainfallMock->shouldReceive('getRainfallRecords')->andReturn($records);
        $rainfallMock->shouldReceive('getSpatialStationRegistry')->andReturn($realRainfall->getSpatialStationRegistry());
        $rainfallMock->shouldReceive('resolveIndicatorIdentity')->andReturnUsing(fn ($id, $n) => $realRainfall->resolveIndicatorIdentity($id, $n));

        $service = $this->makeStationsAndGeoMocks($rainfallMock);
        $res = $service->generateInterpolation();

        $this->assertFalse($res['success']);
        $this->assertSame(0, FactCurahHujanInterpolasi::count());
    }

    public function test_new_full_year_interpolation_preserves_previous_year_history(): void
    {
        FactCurahHujanInterpolasi::query()->delete();
        FactCurahHujanInterpolasi::create([
            'tingkat_wilayah' => 'KAPANEWON',
            'wilayah' => 'Bantul',
            'kecamatan' => 'Bantul',
            'tahun' => 2025,
            'curah_hujan_estimasi_mm' => 2100.00,
            'jarak_stasiun_terdekat_km' => 1.25,
            'jumlah_stasiun_pengamat' => 8,
            'metode_estimasi' => 'IDW_POWER_2_TITIK_REPRESENTATIF',
            'status_estimasi' => 'ESTIMASI_SPASIAL_TIDAK_RESMI',
            'generated_at' => '2025-01-10 08:00:00',
        ]);

        $records = $this->buildFullYearRecords(2026, 190.0);

        $realRainfall = app(RainfallDataService::class);
        $rainfallMock = Mockery::mock(RainfallDataService::class)->makePartial();
        $rainfallMock->shouldReceive('getRainfallRecords')->andReturn($records);
        $rainfallMock->shouldReceive('getSpatialStationRegistry')->andReturn($realRainfall->getSpatialStationRegistry());
        $rainfallMock->shouldReceive('resolveIndicatorIdentity')->andReturnUsing(fn ($id, $n) => $realRainfall->resolveIndicatorIdentity($id, $n));

        $service = $this->makeStationsAndGeoMocks($rainfallMock);
        $res = $service->generateInterpolation();

        $this->assertTrue($res['success']);
        $this->assertSame(2026, $res['year']);

        // Riwayat tahun sebelumnya tidak boleh dihapus, dan tahun baru tersimpan terpisah.
        $this->assertSame(1, FactCurahHujanInterpolasi::where('tahun', 2025)->count());
        $this->assertSame(2, FactCurahHujanInterpolasi::where('tahun', 2026)->count());
    }

    public function test_forced_partial_year_after_full_year_keeps_full_metadata_and_separate_geojson(): void
    {
        FactCurahHujanInterpolasi::query()->delete();

        // 1) Tahun penuh 2025 dijalankan lebih dulu.
        $records = $this->buildFullYearRecords(2025, 200.0);

        $realRainfall = app(RainfallDataService::class);
        $rainfallMock = Mockery::mock(RainfallDataService::class)->makePartial();
        $rainfallMock->shouldReceive('getRainfallRecords')->andReturn($records);
        $rainfallMock->shouldReceive('getSpatialStationRegistry')->andReturn($realRainfall->getSpatialStationRegistry());
        $rainfallMock->shouldReceive('resolveIndicatorIdentity')->andReturnUsing(fn ($id, $n) => $realRainfall->resolveIndicatorIdentity($id, $n));

        $service = $this->makeStationsAndGeoMocks($rainfallMock);
        $res2025 = $service->generateInterpolation();

        $this->assertTrue($res2025['success']);
        $this->assertSame(2025, $res2025['year']);
        $this->assertFileExists(storage_path('app/geospatial/rainfall_kalurahan_2025.geojson'));

        // 2) Tahun parsial 2026 dijalankan secara PAKSA setelah tahun penuh tersedia.
        foreach (['1.03.0015', '1.03.0009', '1.03.0012'] as $stId) {
            for ($m = 1; $m <= 3; $m++) {
                $records[] = [
                    'id_data' => $stId.'.'.str_pad((string) $m, 3, '0', STR_PAD_LEFT),
                    'base_id_data' => $stId,
                    'tahun' => 2026,
                    'bulan' => $m,
                    'jenis_periode' => 'BULANAN',
                    'curah_hujan_mm' => 120.0,
                    'status_data' => 'sementara',
                ];
            }
            $records[] = [
                'id_data' => $stId,
                'base_id_data' => $stId,
                'tahun' => 2026,
                'bulan' => 13,
                'jenis_periode' => 'TAHUNAN',
                'curah_hujan_mm' => 360.0,
                'status_data' => 'sementara',
            ];
        }

        $rainfallMock2 = Mockery::mock(RainfallDataService::class)->makePartial();
        $rainfallMock2->shouldReceive('getRainfallRecords')->andReturn($records);
        $rainfallMock2->shouldReceive('getSpatialStationRegistry')->andReturn($realRainfall->getSpatialStationRegistry());
        $rainfallMock2->shouldReceive('resolveIndicatorIdentity')->andReturnUsing(fn ($id, $n) => $realRainfall->resolveIndicatorIdentity($id, $n));

        $service2 = $this->makeStationsAndGeoMocks($rainfallMock2);
        $res2026 = $service2->generateInterpolation(2026);

        $this->assertTrue($res2026['success']);
        $this->assertSame(2026, $res2026['year']);
        $this->assertTrue($res2026['is_partial']);

        // Kedua tahun tersimpan (riwayat tidak dihapus) dan berkas GeoJSON terpisah per tahun.
        $this->assertSame(2, FactCurahHujanInterpolasi::where('tahun', 2025)->count());
        $this->assertSame(2, FactCurahHujanInterpolasi::where('tahun', 2026)->count());
        $this->assertFileExists(storage_path('app/geospatial/rainfall_kalurahan_2026.geojson'));

        // Metadata utama tetap 2025 FULL, bukan 2026 parsial.
        $preferred = FactCurahHujanInterpolasi::preferredYear();
        $this->assertSame(2025, $preferred['tahun']);
        $this->assertFalse($preferred['is_partial']);

        // GeoJSON yang disajikan harus tahun 2025 (penuh), bukan 2026 (parsial).
        $served = json_decode(app(RainfallDataService::class)->getRainfallLayerGeoJsonString(), true);
        $this->assertSame(2025, (int) ($served['features'][0]['properties']['tahun'] ?? 0));
        $this->assertNotSame('PARTIAL', (string) ($served['features'][0]['properties']['status_data'] ?? ''));

        // Berkas 2026 tetap tersimpan untuk riwayat.
        $file2026 = json_decode((string) file_get_contents(storage_path('app/geospatial/rainfall_kalurahan_2026.geojson')), true);
        $this->assertSame(2026, (int) ($file2026['features'][0]['properties']['tahun'] ?? 0));
        $this->assertSame('PARTIAL', (string) ($file2026['features'][0]['properties']['status_data'] ?? ''));
    }
}
