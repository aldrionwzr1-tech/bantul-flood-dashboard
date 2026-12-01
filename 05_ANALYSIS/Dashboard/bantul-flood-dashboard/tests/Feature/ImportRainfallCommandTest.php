<?php

namespace Tests\Feature;

use App\Models\FactCurahHujan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ImportRainfallCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Pastikan tabel fact_curah_hujan tersedia untuk pengujian
        if (! Schema::hasTable('fact_curah_hujan')) {
            $this->artisan('migrate');
        }

        // Isolasi tes: bersihkan data sebelum tiap metode pengujian
        FactCurahHujan::query()->delete();
    }

    /**
     * Skenario 1: Mode dry-run memvalidasi seluruh 22 file snapshot tanpa menulis ke tabel.
     */
    public function test_import_rainfall_dry_run_memvalidasi_seluruh_file_tanpa_menulis_ke_db(): void
    {
        $initialCount = FactCurahHujan::count();

        $this->artisan('bantul:import-rainfall --dry-run')
            ->expectsOutputToContain('MODE: DRY-RUN')
            ->expectsOutputToContain('Hasil Parsing: 22 berkas valid | 0 gagal')
            ->assertSuccessful();

        $this->assertSame($initialCount, FactCurahHujan::count());
    }

    /**
     * Skenario 2: Import nyata berhasil menulis 1.430 record ke tabel fact_curah_hujan.
     */
    public function test_import_rainfall_berhasil_menulis_1430_record_ke_database(): void
    {
        $this->artisan('bantul:import-rainfall --batch-size=100')
            ->expectsOutputToContain('Sukses mengimpor 1430 record ke tabel fact_curah_hujan')
            ->assertSuccessful();

        $this->assertSame(1430, FactCurahHujan::count());

        // Verifikasi perincian tahunan & bulanan
        $tahunanCount = FactCurahHujan::where('jenis_periode', 'TAHUNAN')->count();
        $bulananCount = FactCurahHujan::where('jenis_periode', 'BULANAN')->count();

        // 22 stasiun × 5 tahun = 110 tahunan; 22 stasiun × 12 bulan × 5 tahun = 1.320 bulanan
        $this->assertSame(110, $tahunanCount);
        $this->assertSame(1320, $bulananCount);
    }

    /**
     * Skenario 3: Upsert idempotent — proses dapat dijalankan berulang kali tanpa duplikasi data.
     */
    public function test_import_rainfall_bersifat_idempotent_tanpa_duplikasi(): void
    {
        // Jalankan import pertama
        $this->artisan('bantul:import-rainfall')->assertSuccessful();
        $countAfterFirst = FactCurahHujan::count();

        // Jalankan import kedua kali
        $this->artisan('bantul:import-rainfall')->assertSuccessful();
        $countAfterSecond = FactCurahHujan::count();

        // Jumlah baris tidak boleh bertambah (tetap 1.430)
        $this->assertSame($countAfterFirst, $countAfterSecond);
        $this->assertSame(1430, $countAfterSecond);
    }

    /**
     * Skenario 4: Nilai null ('n/a', 'tidakada') tetap tersimpan sebagai NULL, tidak berubah jadi 0.0.
     */
    public function test_import_rainfall_mempertahankan_nilai_null_tanpa_mengubah_menjadi_angka_palsu(): void
    {
        $this->artisan('bantul:import-rainfall')->assertSuccessful();

        // Cari record yang diketahui bernilai null di Pos Hujan (misal 9.29.0002)
        $nullRecord = FactCurahHujan::where('id_data', '9.29.0002')
            ->whereNull('curah_hujan_mm')
            ->first();

        $this->assertNotNull($nullRecord);
        $this->assertNull($nullRecord->curah_hujan_mm);
        $this->assertContains(strtolower(trim($nullRecord->value_raw)), ['n/a', 'tidakada', '']);
    }
}
