<?php

namespace Tests\Feature;

use App\Models\FactCurahHujan;
use App\Services\RainfallDataService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Regresi Tahap P14I.5G: deteksi perubahan aktual curah hujan.
 */
class RainfallChangeDetectionTest extends TestCase
{
    private $service;

    protected function setUp(): void
    {
        parent::setUp();
        FactCurahHujan::query()->delete();

        $this->service = new class(storage_path('app/rainfall_api_json')) extends RainfallDataService {
            public function persistForTest(array $records): array
            {
                return DB::transaction(fn (): array => $this->persistDbRecords($records));
            }
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function record(int $year, int $month, mixed $value): array
    {
        return [
            'id_data' => sprintf('1.03.0013.%03d', $month),
            'nama_indikator' => 'Uji',
            'tahun' => $year,
            'bulan' => $month,
            'jenis_periode' => 'BULANAN',
            'curah_hujan_mm' => $value,
            'value_raw' => $value === null ? 'n/a' : (string) $value,
            'status_data' => $value === null ? 'tidakada' : 'tetap',
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    private function seedFact(int $year, int $month, ?float $value): void
    {
        FactCurahHujan::updateOrCreate(
            ['id_data' => sprintf('1.03.0013.%03d', $month), 'tahun' => $year, 'bulan' => $month],
            ['nama_indikator' => 'Uji', 'jenis_periode' => 'BULANAN', 'curah_hujan_mm' => $value, 'status_data' => $value === null ? 'tidakada' : 'tetap']
        );
    }

    public function test_numeric_revision_is_detected(): void
    {
        $this->seedFact(2024, 1, 100.0);

        $stats = $this->service->persistForTest([$this->record(2024, 1, 120.0)]);

        $this->assertSame(1, $stats['changes']['count']);
        $this->assertSame(1, $stats['changes']['revised']);
        $this->assertSame([2024], $stats['changes']['years']);
        $this->assertEqualsWithDelta(100.0, $stats['changes']['examples'][0]['sebelum'], 0.0001);
        $this->assertEqualsWithDelta(120.0, $stats['changes']['examples'][0]['sesudah'], 0.0001);
    }

    public function test_identical_value_is_not_a_change(): void
    {
        $this->seedFact(2024, 1, 100.0);

        $stats = $this->service->persistForTest([$this->record(2024, 1, 100.0)]);

        $this->assertSame(0, $stats['changes']['count']);
    }

    public function test_null_retained_is_not_a_change(): void
    {
        $this->seedFact(2024, 1, 100.0);

        $stats = $this->service->persistForTest([$this->record(2024, 1, null)]);

        $this->assertSame(0, $stats['changes']['count']);
        $this->assertSame(1, $stats['retraction_candidates']);
        $this->assertEqualsWithDelta(100.0, (float) FactCurahHujan::first()->curah_hujan_mm, 0.0001);
    }

    public function test_new_zero_is_a_numeric_change(): void
    {
        $stats = $this->service->persistForTest([$this->record(2024, 1, 0)]);

        $this->assertSame(1, $stats['changes']['count']);
        $this->assertSame(1, $stats['changes']['inserted']);
    }

    public function test_new_null_is_inserted_without_change(): void
    {
        $stats = $this->service->persistForTest([$this->record(2024, 1, null)]);

        $this->assertSame(0, $stats['changes']['count']);
        $this->assertSame(1, FactCurahHujan::count());
        $this->assertNull(FactCurahHujan::first()->curah_hujan_mm);
    }

    public function test_null_existing_filled_by_numeric_is_a_change(): void
    {
        $this->seedFact(2024, 1, null);

        $stats = $this->service->persistForTest([$this->record(2024, 1, 50.0)]);

        $this->assertSame(1, $stats['changes']['count']);
        $this->assertSame(1, $stats['changes']['filled']);
    }
}
