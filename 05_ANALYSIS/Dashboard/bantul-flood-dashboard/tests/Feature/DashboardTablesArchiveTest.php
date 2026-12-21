<?php

namespace Tests\Feature;

use App\Models\FactCurahHujanInterpolasi;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Regresi Tahap P13B.7: integrasi CSV Dashboard/tables ke PostgreSQL.
 */
class DashboardTablesArchiveTest extends TestCase
{
    private const IDW_HEADER = 'tingkat_wilayah,wilayah,kecamatan,tahun,curah_hujan_estimasi_mm,jumlah_lokasi_stasiun,jumlah_seri_sumber,jarak_stasiun_terdekat_km,metode_estimasi,metode_geometri_wilayah,status_estimasi';

    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempDir = sys_get_temp_dir().'/bantul_tables_'.uniqid();
        @mkdir($this->tempDir, 0755, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->tempDir.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->tempDir);
        parent::tearDown();
    }

    private function writeCsv(string $name, string $content): string
    {
        $path = $this->tempDir.'/'.$name;
        file_put_contents($path, $content);

        return $path;
    }

    private function writeIdwCsv(): string
    {
        return $this->writeCsv('dashboard_rainfall_area_estimate.csv', self::IDW_HEADER."\n"
            .'KALURAHAN,Bantul,Bantul,2021,2100.5,8,8,1.25,IDW_POWER_2_TITIK_REPRESENTATIF,TITIK_REPRESENTATIF_POLIGON_KALURAHAN,ESTIMASI_SPASIAL_TIDAK_RESMI'."\n"
            .'KALURAHAN,Bantul,Bantul,2024,2400.0,8,8,1.30,IDW_POWER_2_TITIK_REPRESENTATIF,TITIK_REPRESENTATIF_POLIGON_KALURAHAN,ESTIMASI_SPASIAL_TIDAK_RESMI'."\n"
            .'KALURAHAN,Bantul,Bantul,2025,9999.0,8,8,1.35,IDW_POWER_2_TITIK_REPRESENTATIF,TITIK_REPRESENTATIF_POLIGON_KALURAHAN,ESTIMASI_SPASIAL_TIDAK_RESMI');
    }

    public function test_idw_csv_is_archived_with_provenance(): void
    {
        $path = $this->writeIdwCsv();

        $this->artisan('bantul:import-dashboard-tables', ['--dir' => $this->tempDir, '--include-idw' => true])->assertExitCode(0);

        $this->assertSame(3, DB::table('legacy_idw_area_estimates')->count());

        $source = DB::table('legacy_dashboard_table_sources')
            ->where('table_name', 'dashboard_rainfall_area_estimate')
            ->first();
        $this->assertNotNull($source);
        $this->assertSame(hash_file('sha256', $path), $source->source_sha256);
        $this->assertSame(3, (int) $source->row_count);
        $this->assertSame('ARCHIVE', $source->classification);

        $row2025 = DB::table('legacy_idw_area_estimates')->where('tahun', 2025)->first();
        $this->assertNotNull($row2025);
        $this->assertEqualsWithDelta(9999.0, (float) $row2025->curah_hujan_estimasi_mm, 0.001);
        $this->assertSame(4, (int) $row2025->source_row_number, 'Header = baris 1.');
        $this->assertSame(hash_file('sha256', $path), $row2025->source_sha256);
        $this->assertSame('Bantul', json_decode($row2025->raw_payload, true)['wilayah']);
    }

    public function test_import_is_idempotent_by_source_sha(): void
    {
        $this->writeIdwCsv();

        $this->artisan('bantul:import-dashboard-tables', ['--dir' => $this->tempDir, '--include-idw' => true])->assertExitCode(0);
        $this->artisan('bantul:import-dashboard-tables', ['--dir' => $this->tempDir, '--include-idw' => true])->assertExitCode(0);

        $this->assertSame(3, DB::table('legacy_idw_area_estimates')->count());
        $this->assertSame(1, DB::table('legacy_dashboard_table_sources')->count());
    }

    public function test_generic_table_is_archived_as_exact_payload(): void
    {
        $this->writeCsv('dashboard_limitations.csv', "Area,Status,Catatan\nA,Terbatas,catatan satu\nB,Tersedia,catatan dua");

        $this->artisan('bantul:import-dashboard-tables', ['--dir' => $this->tempDir, '--include-idw' => true])->assertExitCode(0);

        $this->assertSame(2, DB::table('legacy_dashboard_table_rows')->count());

        $source = DB::table('legacy_dashboard_table_sources')->where('table_name', 'dashboard_limitations')->first();
        $this->assertNotNull($source);
        $this->assertSame(0, (int) $source->reconstructable_from_operational);

        $payload = json_decode(DB::table('legacy_dashboard_table_rows')->orderBy('id')->first()->payload, true);
        $this->assertSame('A', $payload['Area']);
        $this->assertSame('Terbatas', $payload['Status']);
    }

    public function test_idw_history_command_reads_archive_and_preserves_2025(): void
    {
        FactCurahHujanInterpolasi::query()->delete();
        FactCurahHujanInterpolasi::create([
            'tingkat_wilayah' => 'KALURAHAN',
            'wilayah' => 'Bantul',
            'kecamatan' => 'Bantul',
            'tahun' => 2025,
            'curah_hujan_estimasi_mm' => 1111.0,
            'jumlah_stasiun_pengamat' => 8,
            'metode_estimasi' => 'IDW_POWER_2_TITIK_REPRESENTATIF',
            'status_estimasi' => 'ESTIMASI_SPASIAL_TIDAK_RESMI',
        ]);
        $this->writeIdwCsv();

        $this->artisan('bantul:import-dashboard-tables', ['--dir' => $this->tempDir, '--include-idw' => true])->assertExitCode(0);
        $this->artisan('bantul:import-idw-history', ['--from-year' => 2021, '--to-year' => 2024])->assertExitCode(0);

        $this->assertSame(1, FactCurahHujanInterpolasi::where('tahun', 2025)->count());
        $this->assertEqualsWithDelta(1111.0, (float) FactCurahHujanInterpolasi::where('tahun', 2025)->first()->curah_hujan_estimasi_mm, 0.001);
        $this->assertEqualsWithDelta(2100.5, (float) FactCurahHujanInterpolasi::where('tahun', 2021)->first()->curah_hujan_estimasi_mm, 0.001);
        $this->assertEqualsWithDelta(2400.0, (float) FactCurahHujanInterpolasi::where('tahun', 2024)->first()->curah_hujan_estimasi_mm, 0.001);
        $this->assertSame(0, FactCurahHujanInterpolasi::where('tahun', 2025)->where('curah_hujan_estimasi_mm', 9999)->count());

        // Idempoten: eksekusi ulang tidak menambah baris.
        $this->artisan('bantul:import-idw-history', ['--from-year' => 2021, '--to-year' => 2024])->assertExitCode(0);
        $this->assertSame(3, FactCurahHujanInterpolasi::count());
    }

    public function test_idw_history_command_legacy_file_option_still_works(): void
    {
        FactCurahHujanInterpolasi::query()->delete();
        $path = $this->writeIdwCsv();

        $this->artisan('bantul:import-idw-history', [
            '--file' => $path,
            '--from-year' => 2021,
            '--to-year' => 2024,
        ])->assertExitCode(0);

        $this->assertSame(2, FactCurahHujanInterpolasi::count());
    }

    public function test_idw_history_command_without_archive_fails_clearly(): void
    {
        $this->artisan('bantul:import-idw-history', ['--from-year' => 2021, '--to-year' => 2024])
            ->assertExitCode(1);
    }

    public function test_idw_csv_is_skipped_by_default(): void
    {
        $this->writeIdwCsv();

        $this->artisan('bantul:import-dashboard-tables', ['--dir' => $this->tempDir])->assertExitCode(0);

        $this->assertSame(0, DB::table('legacy_idw_area_estimates')->count());
        $this->assertSame(
            0,
            DB::table('legacy_dashboard_table_sources')->where('table_name', 'dashboard_rainfall_area_estimate')->count()
        );
    }
}
