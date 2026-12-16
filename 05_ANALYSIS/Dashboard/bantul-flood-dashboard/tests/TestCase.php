<?php

namespace Tests;

use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    /**
     * Seeder deterministik yang dijalankan sekali setelah migrate:fresh.
     *
     * @var class-string
     */
    protected $seeder = TestingSeeder::class;

    protected function setUp(): void
    {
        $this->assertSafeTestingEnvironmentFromPhpunit();

        parent::setUp();

        $this->assertIsolatedTestingDatabase();
    }

    /**
     * Cek sebelum aplikasi boot agar migrate:fresh tidak pernah menyentuh
     * database pengembangan (SQLite manual maupun PostgreSQL).
     */
    private function assertSafeTestingEnvironmentFromPhpunit(): void
    {
        $connection = $_ENV['DB_CONNECTION'] ?? $_SERVER['DB_CONNECTION'] ?? getenv('DB_CONNECTION');
        $database = $_ENV['DB_DATABASE'] ?? $_SERVER['DB_DATABASE'] ?? getenv('DB_DATABASE');

        if ($connection !== 'sqlite' || $database !== ':memory:') {
            throw new RuntimeException(
                'Test dibatalkan: pengujian wajib memakai SQLite in-memory. '
                ."Ditemukan DB_CONNECTION={$connection}, DB_DATABASE={$database}. "
                .'Periksa phpunit.xml sebelum menjalankan test.'
            );
        }
    }

    /**
     * Cek setelah aplikasi boot sebagai lapisan pengaman kedua.
     */
    private function assertIsolatedTestingDatabase(): void
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();
        $database = $connection->getConfig('database');

        if ($driver !== 'sqlite' || $database !== ':memory:') {
            throw new RuntimeException(
                'Test dibatalkan: koneksi database aktif bukan SQLite in-memory '
                ."(driver={$driver}, database={$database})."
            );
        }

        if (! app()->environment('testing')) {
            throw new RuntimeException('Test dibatalkan: APP_ENV bukan "testing".');
        }
    }
}
