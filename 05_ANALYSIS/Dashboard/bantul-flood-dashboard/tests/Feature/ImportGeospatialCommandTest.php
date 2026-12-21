<?php

namespace Tests\Feature;

use App\Models\DimKalurahan;
use App\Models\DimKapanewon;
use App\Models\DimStasiun;
use App\Models\FactCurahHujanInterpolasi;
use App\Models\FactPermukimanRawan;
use App\Models\FactRisikoBanjir;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ImportGeospatialCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Pastikan tabel migrasi tersedia
        if (! Schema::hasTable('dim_kapanewon')) {
            $this->artisan('migrate');
        }

        // Isolasi tes: bersihkan data sebelum tiap metode pengujian
        FactCurahHujanInterpolasi::query()->delete();
        FactPermukimanRawan::query()->delete();
        FactRisikoBanjir::query()->delete();
        DimStasiun::query()->delete();
        DimKalurahan::query()->delete();
        DimKapanewon::query()->delete();
    }

    /**
     * Skenario 1: Dry-run memvalidasi geometri seluruh 6 dataset tanpa menulis ke database.
     */
    public function test_dry_run_memvalidasi_seluruh_dataset_tanpa_menulis_ke_database(): void
    {
        $this->artisan('bantul:import-geospatial --dry-run')
            ->expectsOutputToContain('MODE: DRY-RUN')
            ->expectsOutputToContain('Kapanewon')
            ->expectsOutputToContain('Kalurahan')
            ->expectsOutputToContain('Stasiun Hujan')
            ->expectsOutputToContain('Risiko Banjir (249 Poligon)')
            ->expectsOutputToContain('Permukiman Rawan (2016-2024)')
            ->assertSuccessful();

        $this->assertSame(0, DimKapanewon::count());
        $this->assertSame(0, DimKalurahan::count());
        $this->assertSame(0, DimStasiun::count());
        $this->assertSame(0, FactRisikoBanjir::count());
        $this->assertSame(0, FactPermukimanRawan::count());
        $this->assertSame(0, FactCurahHujanInterpolasi::count());
    }

    /**
     * Skenario 2: Import nyata menulis record ke masing-masing tabel dengan jumlah persis.
     */
    public function test_import_geospatial_berhasil_menulis_seluruh_dataset_ke_database(): void
    {
        $this->artisan('bantul:import-geospatial')
            ->assertSuccessful();

        $this->assertSame(17, DimKapanewon::count(), 'dim_kapanewon harus 17');
        $this->assertSame(75, DimKalurahan::count(), 'dim_kalurahan harus 75');
        $this->assertSame(9, DimStasiun::count(), 'dim_stasiun harus 9');
        $this->assertSame(249, FactRisikoBanjir::count(), 'fact_risiko_banjir harus 249');
        $this->assertSame(828, FactPermukimanRawan::count(), 'fact_permukiman_rawan harus 828');
        $this->assertSame(0, FactCurahHujanInterpolasi::count(), 'Default tidak boleh mengimpor IDW');

        // Verifikasi rincian risiko banjir
        $this->assertSame(127, FactRisikoBanjir::where('kategori_risiko', 'Rendah')->count());
        $this->assertSame(15, FactRisikoBanjir::where('kategori_risiko', 'Sedang')->count());
        $this->assertSame(107, FactRisikoBanjir::where('kategori_risiko', 'Tinggi')->count());

        // Verifikasi rincian permukiman rawan
        $this->assertSame(153, FactPermukimanRawan::where('level_wilayah', 'KAPANEWON')->count());
        $this->assertSame(675, FactPermukimanRawan::where('level_wilayah', 'KALURAHAN')->count());
    }

    /**
     * Skenario 3: Upsert bersifat idempotent — proses berulang tidak menduplikasi data.
     */
    public function test_import_geospatial_bersifat_idempotent_tanpa_duplikasi(): void
    {
        // Run ke-1
        $this->artisan('bantul:import-geospatial')->assertSuccessful();

        $kapanewonCount1 = DimKapanewon::count();
        $kalurahanCount1 = DimKalurahan::count();
        $stasiunCount1 = DimStasiun::count();
        $risikoCount1 = FactRisikoBanjir::count();
        $permukimanCount1 = FactPermukimanRawan::count();
        $interpolasiCount1 = FactCurahHujanInterpolasi::count();

        // Run ke-2
        $this->artisan('bantul:import-geospatial')->assertSuccessful();

        $this->assertSame($kapanewonCount1, DimKapanewon::count());
        $this->assertSame($kalurahanCount1, DimKalurahan::count());
        $this->assertSame($stasiunCount1, DimStasiun::count());
        $this->assertSame($risikoCount1, FactRisikoBanjir::count());
        $this->assertSame($permukimanCount1, FactPermukimanRawan::count());
        $this->assertSame($interpolasiCount1, FactCurahHujanInterpolasi::count());
    }

    /**
     * Skenario 4: Kolom geometri tersimpan dengan format SRID=4326 dan tidak null.
     */
    public function test_geometri_tersimpan_dengan_srid_4326_valid(): void
    {
        $this->artisan('bantul:import-geospatial')->assertSuccessful();

        $kapanewon = DimKapanewon::first();
        $this->assertNotNull($kapanewon->geom);
        $this->assertStringStartsWith('SRID=4326;MULTIPOLYGON', (string) $kapanewon->geom);

        $kalurahan = DimKalurahan::first();
        $this->assertNotNull($kalurahan->geom);
        $this->assertStringStartsWith('SRID=4326;MULTIPOLYGON', (string) $kalurahan->geom);

        $stasiun = DimStasiun::first();
        $this->assertNotNull($stasiun->geom);
        $this->assertStringStartsWith('SRID=4326;POINT', (string) $stasiun->geom);

        $risiko = FactRisikoBanjir::first();
        $this->assertNotNull($risiko->geom);
        $this->assertStringStartsWith('SRID=4326;MULTIPOLYGON', (string) $risiko->geom);
    }

    /**
     * Skenario 5: Pilihan opsi `--dataset` dapat mengimpor dataset spesifik secara terisolasi.
     */
    public function test_import_geospatial_dengan_opsi_dataset_spesifik(): void
    {
        $this->artisan('bantul:import-geospatial --dataset=kapanewon')->assertSuccessful();

        $this->assertSame(17, DimKapanewon::count());
        $this->assertSame(0, DimKalurahan::count());
        $this->assertSame(0, DimStasiun::count());
        $this->assertSame(0, FactRisikoBanjir::count());
        $this->assertSame(0, FactPermukimanRawan::count());
        $this->assertSame(0, FactCurahHujanInterpolasi::count());
    }

    public function test_import_idw_hanya_dengan_opsi_eksplisit(): void
    {
        $this->artisan('bantul:import-geospatial --dataset=interpolasi')->assertSuccessful();

        $this->assertGreaterThan(0, FactCurahHujanInterpolasi::count());
        $this->assertSame(0, DimKapanewon::count(), 'Opt-in IDW tidak boleh mengimpor dataset resmi.');
    }
}

