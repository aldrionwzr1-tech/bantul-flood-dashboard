<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Seeder deterministik khusus pengujian.
 *
 * Sumber data adalah snapshot JSON yang dibekukan di tests/fixtures/testing-dataset.json.
 * Seeder ini tidak pernah membaca database aplikasi dan menolak berjalan di luar
 * environment "testing" agar tidak mungkin menyentuh database pengembangan/produksi.
 */
class TestingSeeder extends Seeder
{
    public const DATASET_PATH = 'tests/fixtures/testing-dataset.json';

    /**
     * Urutan wajib mengikuti relasi foreign key.
     *
     * @var list<string>
     */
    private const TABLE_ORDER = [
        'dim_kapanewon',
        'dim_kalurahan',
        'dim_stasiun',
        'fact_curah_hujan',
        'fact_risiko_banjir',
        'fact_permukiman_rawan',
        'fact_curah_hujan_interpolasi',
        'api_sync_logs',
    ];

    public function run(): void
    {
        if (! app()->environment('testing')) {
            throw new RuntimeException(
                'TestingSeeder hanya boleh dijalankan pada environment "testing". '
                .'Database aplikasi tidak boleh diisi oleh seeder ini.'
            );
        }

        $path = base_path(self::DATASET_PATH);

        if (! is_file($path)) {
            throw new RuntimeException("Dataset pengujian tidak ditemukan: {$path}");
        }

        $contents = file_get_contents($path);

        if ($contents === false) {
            throw new RuntimeException("Dataset pengujian tidak dapat dibaca: {$path}");
        }

        $dataset = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        $tables = $dataset['tables'] ?? null;

        if (! is_array($tables)) {
            throw new RuntimeException("Struktur dataset pengujian tidak valid: {$path}");
        }

        DB::transaction(function () use ($tables): void {
            foreach (self::TABLE_ORDER as $table) {
                $rows = $tables[$table] ?? [];

                if (! is_array($rows)) {
                    throw new RuntimeException("Data tabel '{$table}' pada dataset pengujian tidak valid.");
                }

                foreach (array_chunk($rows, 200) as $chunk) {
                    DB::table($table)->insert($chunk);
                }
            }
        });
    }
}
