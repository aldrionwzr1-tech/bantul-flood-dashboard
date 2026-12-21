<?php

namespace Tests\Feature;

use App\Models\FactCurahHujanInterpolasi;
use Tests\TestCase;

/**
 * Regresi Tahap P2: import riwayat IDW dari CSV.
 * Harness tetap SQLite in-memory (phpunit.xml Tahap 5.2).
 */
class ImportIdwHistoryCommandTest extends TestCase
{
    private string $csvPath;

    private const HEADER = 'tingkat_wilayah,wilayah,kecamatan,tahun,curah_hujan_estimasi_mm,jumlah_lokasi_stasiun,jumlah_seri_sumber,jarak_stasiun_terdekat_km,metode_estimasi,metode_geometri_wilayah,status_estimasi';

    protected function setUp(): void
    {
        parent::setUp();
        // Isolasi dari dataset harness: tabel IDW dikosongkan per test.
        FactCurahHujanInterpolasi::query()->delete();
        $this->csvPath = sys_get_temp_dir().'/bantul_idw_import_'.uniqid().'.csv';
    }

    protected function tearDown(): void
    {
        if (is_file($this->csvPath)) {
            @unlink($this->csvPath);
        }
        parent::tearDown();
    }

    private function writeCsv(array $lines): void
    {
        file_put_contents($this->csvPath, self::HEADER."\n".implode("\n", $lines)."\n");
    }

    private function seed2025(): void
    {
        FactCurahHujanInterpolasi::create([
            'tingkat_wilayah' => 'KALURAHAN',
            'wilayah' => 'Bantul',
            'kecamatan' => 'Bantul',
            'tahun' => 2025,
            'curah_hujan_estimasi_mm' => 1111.0,
            'jarak_stasiun_terdekat_km' => 1.0,
            'jumlah_stasiun_pengamat' => 8,
            'metode_estimasi' => 'IDW_POWER_2_TITIK_REPRESENTATIF',
            'status_estimasi' => 'ESTIMASI_SPASIAL_TIDAK_RESMI',
            'generated_at' => now(),
        ]);
    }

    public function test_import_inserts_only_requested_years_and_preserves_2025(): void
    {
        $this->seed2025();
        $this->writeCsv([
            'KALURAHAN,Bantul,Bantul,2025,9999.00,8,8,1.0,IDW_POWER_2_TITIK_REPRESENTATIF,TITIK_REPRESENTATIF_POLIGON_KALURAHAN,ESTIMASI_SPASIAL_TIDAK_RESMI',
            'KALURAHAN,Bantul,Bantul,2021,2100.00,8,8,1.0,IDW_POWER_2_TITIK_REPRESENTATIF,TITIK_REPRESENTATIF_POLIGON_KALURAHAN,ESTIMASI_SPASIAL_TIDAK_RESMI',
            'KALURAHAN,Bantul,Bantul,2022,2200.00,8,8,1.0,IDW_POWER_2_TITIK_REPRESENTATIF,TITIK_REPRESENTATIF_POLIGON_KALURAHAN,ESTIMASI_SPASIAL_TIDAK_RESMI',
            'KALURAHAN,Bantul,Bantul,2023,2300.00,8,8,1.0,IDW_POWER_2_TITIK_REPRESENTATIF,TITIK_REPRESENTATIF_POLIGON_KALURAHAN,ESTIMASI_SPASIAL_TIDAK_RESMI',
            'KALURAHAN,Bantul,Bantul,2024,2400.00,8,8,1.0,IDW_POWER_2_TITIK_REPRESENTATIF,TITIK_REPRESENTATIF_POLIGON_KALURAHAN,ESTIMASI_SPASIAL_TIDAK_RESMI',
            'KAPANEWON,Sedayu,Sedayu,2024,100.50,8,8,2.5,IDW_POWER_2_TITIK_REPRESENTATIF,TITIK_REPRESENTATIF_POLIGON_KAPANEWON,ESTIMASI_SPASIAL_TIDAK_RESMI',
            // Duplikat identik: harus dideduplikasi, bukan error.
            'KALURAHAN,Bantul,Bantul,2021,2100.00,8,8,1.0,IDW_POWER_2_TITIK_REPRESENTATIF,TITIK_REPRESENTATIF_POLIGON_KALURAHAN,ESTIMASI_SPASIAL_TIDAK_RESMI',
        ]);

        $this->artisan('bantul:import-idw-history', ['--file' => $this->csvPath])->assertExitCode(0);

        // 2025 tidak berubah.
        $row2025 = FactCurahHujanInterpolasi::where('tahun', 2025)->first();
        $this->assertNotNull($row2025);
        $this->assertEqualsWithDelta(1111.0, (float) $row2025->curah_hujan_estimasi_mm, 0.001);

        // 2021-2024 masuk, 2025 dari CSV diabaikan.
        $this->assertSame(1, FactCurahHujanInterpolasi::where('tahun', 2025)->count());
        $this->assertSame(1, FactCurahHujanInterpolasi::where('tahun', 2021)->count());
        $this->assertSame(1, FactCurahHujanInterpolasi::where('tahun', 2022)->count());
        $this->assertSame(1, FactCurahHujanInterpolasi::where('tahun', 2023)->count());
        $this->assertSame(2, FactCurahHujanInterpolasi::where('tahun', 2024)->count());

        $row2021 = FactCurahHujanInterpolasi::where('tahun', 2021)->first();
        $this->assertEqualsWithDelta(2100.0, (float) $row2021->curah_hujan_estimasi_mm, 0.001);
        $this->assertSame(8, (int) $row2021->jumlah_stasiun_pengamat);
        $this->assertSame('ESTIMASI_SPASIAL_TIDAK_RESMI', $row2021->status_estimasi);
    }

    public function test_import_is_idempotent(): void
    {
        $this->writeCsv([
            'KALURAHAN,Bantul,Bantul,2021,2100.00,8,8,1.0,IDW_POWER_2_TITIK_REPRESENTATIF,TITIK_REPRESENTATIF_POLIGON_KALURAHAN,ESTIMASI_SPASIAL_TIDAK_RESMI',
            'KALURAHAN,Bantul,Bantul,2022,2200.00,8,8,1.0,IDW_POWER_2_TITIK_REPRESENTATIF,TITIK_REPRESENTATIF_POLIGON_KALURAHAN,ESTIMASI_SPASIAL_TIDAK_RESMI',
        ]);

        $this->artisan('bantul:import-idw-history', ['--file' => $this->csvPath])->assertExitCode(0);
        $this->assertSame(2, FactCurahHujanInterpolasi::count());

        $this->artisan('bantul:import-idw-history', ['--file' => $this->csvPath])->assertExitCode(0);
        $this->assertSame(2, FactCurahHujanInterpolasi::count(), 'Eksekusi ulang tidak boleh menambah baris.');
    }

    public function test_dry_run_writes_nothing(): void
    {
        $this->writeCsv([
            'KALURAHAN,Bantul,Bantul,2021,2100.00,8,8,1.0,IDW_POWER_2_TITIK_REPRESENTATIF,TITIK_REPRESENTATIF_POLIGON_KALURAHAN,ESTIMASI_SPASIAL_TIDAK_RESMI',
        ]);

        $this->artisan('bantul:import-idw-history', ['--file' => $this->csvPath, '--dry-run' => true])->assertExitCode(0);
        $this->assertSame(0, FactCurahHujanInterpolasi::count());
    }

    public function test_invalid_csv_aborts_without_partial_insert(): void
    {
        $this->writeCsv([
            'KALURAHAN,Bantul,Bantul,2021,2100.00,8,8,1.0,IDW_POWER_2_TITIK_REPRESENTATIF,TITIK_REPRESENTATIF_POLIGON_KALURAHAN,ESTIMASI_SPASIAL_TIDAK_RESMI',
            'KALURAHAN,Pleret,Pleret,2024,bukan-angka,8,8,1.0,IDW_POWER_2_TITIK_REPRESENTATIF,TITIK_REPRESENTATIF_POLIGON_KALURAHAN,ESTIMASI_SPASIAL_TIDAK_RESMI',
        ]);

        $this->artisan('bantul:import-idw-history', ['--file' => $this->csvPath])->assertExitCode(1);
        $this->assertSame(0, FactCurahHujanInterpolasi::count(), 'Tidak boleh ada insert sebagian.');
    }

    public function test_service_reads_imported_history(): void
    {
        $this->writeCsv([
            'KALURAHAN,Bantul,Bantul,2021,2100.00,8,8,1.0,IDW_POWER_2_TITIK_REPRESENTATIF,TITIK_REPRESENTATIF_POLIGON_KALURAHAN,ESTIMASI_SPASIAL_TIDAK_RESMI',
            'KALURAHAN,Bantul,Bantul,2022,2200.00,7,7,1.5,IDW_POWER_2_TITIK_REPRESENTATIF,TITIK_REPRESENTATIF_POLIGON_KALURAHAN,ESTIMASI_SPASIAL_TIDAK_RESMI',
        ]);

        $this->artisan('bantul:import-idw-history', ['--file' => $this->csvPath])->assertExitCode(0);

        $years = \App\Models\FactCurahHujanInterpolasi::query()
            ->distinct()
            ->pluck('tahun')
            ->map(static fn ($y): string => (string) $y)
            ->sort()
            ->values()
            ->all();

        $this->assertSame(['2021', '2022'], $years);
    }
}
