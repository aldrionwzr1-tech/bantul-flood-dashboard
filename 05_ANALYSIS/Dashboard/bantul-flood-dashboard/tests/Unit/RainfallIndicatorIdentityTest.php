<?php

namespace Tests\Unit;

use App\Services\RainfallDataService;
use App\Services\RainfallInterpolationService;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class RainfallIndicatorIdentityTest extends TestCase
{
    protected function tearDown(): void
    {
        app(RainfallDataService::class)->clearCache();
        parent::tearDown();
    }

    public function test_all_22_indicators_have_unique_identity_and_consistent_records(): void
    {
        $service = app(RainfallDataService::class);
        $registry = $service->getIndicatorRegistry();

        $this->assertCount(22, $registry);

        $names = array_column($registry, 'nama_stasiun');
        $this->assertCount(22, array_unique($names), 'Semua 22 indikator harus memiliki nama_stasiun kanonis yang unik.');

        $spatial = $service->getSpatialStationRegistry();
        $this->assertCount(9, $spatial);

        $records = $service->getRainfallRecords(true);
        $this->assertCount(1430, $records);

        $grouped = [];
        foreach ($records as $r) {
            $baseId = $r['base_id_data'] ?? '';
            $this->assertArrayHasKey($baseId, $registry);
            $grouped[$baseId]['names'][$r['nama_stasiun']] = true;
            $grouped[$baseId]['count'] = ($grouped[$baseId]['count'] ?? 0) + 1;
        }

        $this->assertCount(22, $grouped);
        foreach ($grouped as $baseId => $info) {
            $this->assertSame(65, $info['count'], "Indikator {$baseId} harus memiliki tepat 65 record (5 tahun x 13 periode).");
            $this->assertCount(1, $info['names'], "Indikator {$baseId} harus konsisten satu nama_stasiun.");
        }
    }

    public function test_sedayu_and_bpp_sedayu_are_strictly_isolated_by_id_data(): void
    {
        $dataService = app(RainfallDataService::class);
        $interpService = app(RainfallInterpolationService::class);

        $records = $dataService->getRainfallRecords(true);
        $sedayuRecords = array_values(array_filter($records, fn ($r) => ($r['base_id_data'] ?? '') === '1.03.0017'));
        $bppSedayuRecords = array_values(array_filter($records, fn ($r) => ($r['base_id_data'] ?? '') === '9.29.0008'));

        $this->assertCount(65, $sedayuRecords);
        $this->assertCount(65, $bppSedayuRecords);
        $this->assertSame('Sedayu', $sedayuRecords[0]['nama_stasiun']);
        $this->assertSame('BPP Sedayu', $bppSedayuRecords[0]['nama_stasiun']);

        // Pada 2025: 1.03.0017 bernilai NULL, sedangkan 9.29.0008 (BPP Sedayu) bernilai 2123.0 mm
        // Resolusi interpolasi untuk Stasiun Sedayu (1.03.0017) TIDAK BOLEH mengambil nilai dari 9.29.0008
        $coords = [
            'Stasiun Sedayu' => ['lng' => 110.24920, 'lat' => -7.84721],
        ];
        $resolved = $interpService->resolveAnnualStationValues($records, 2025, $coords);
        $this->assertArrayNotHasKey('Stasiun Sedayu', $resolved);

        // Pada getStationSummary(): Stasiun Sedayu (1.03.0017) harus beridentitas 1.03.0017 dengan 4 tahun valid (2021-2024)
        $summary = $dataService->getStationSummary(true);
        $sedayuSummary = null;
        foreach ($summary as $st) {
            if ($st['nama_stasiun'] === 'Stasiun Sedayu') {
                $sedayuSummary = $st;
                break;
            }
        }
        $this->assertNotNull($sedayuSummary);
        $this->assertSame('1.03.0017', $sedayuSummary['id_data']);
        $this->assertSame('4', $sedayuSummary['jumlah_record']);
        $this->assertSame(48, $sedayuSummary['monthly_obs_count']);
    }

    public function test_id_data_takes_precedence_over_ambiguous_name_in_interpolation(): void
    {
        $interpService = app(RainfallInterpolationService::class);
        $coords = [
            'Stasiun Sedayu' => ['lng' => 110.24920, 'lat' => -7.84721],
            'Stasiun Gedongan' => ['lng' => 110.26761, 'lat' => -7.95394],
        ];

        $synthetic = [
            // BPP Sedayu (9.29.0008) meski tertulis 'Sedayu', harus ditolak untuk stasiun spasial 1.03.0017
            ['id_data' => '9.29.0008', 'nama_stasiun' => 'Sedayu', 'tahun' => 2025, 'jenis_periode' => 'TAHUNAN', 'curah_hujan_mm' => 2123.0, 'status_data' => 'tetap'],
            // Stasiun Gedongan (1.03.0015) diterima
            ['id_data' => '1.03.0015', 'nama_stasiun' => 'Gedongan', 'tahun' => 2025, 'jenis_periode' => 'TAHUNAN', 'curah_hujan_mm' => 2489.0, 'status_data' => 'tetap'],
        ];

        $resolved = $interpService->resolveAnnualStationValues($synthetic, 2025, $coords);

        $this->assertArrayNotHasKey('Stasiun Sedayu', $resolved);
        $this->assertArrayHasKey('Stasiun Gedongan', $resolved);
        $this->assertSame('1.03.0015', $resolved['Stasiun Gedongan']['id_data']);
        $this->assertEqualsWithDelta(2489.0, $resolved['Stasiun Gedongan']['curah_hujan_mm'], 0.01);
    }
}
