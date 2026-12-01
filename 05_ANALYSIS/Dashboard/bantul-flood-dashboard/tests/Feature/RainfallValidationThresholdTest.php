<?php

namespace Tests\Feature;

use App\Services\RainfallDataService;
use Tests\TestCase;

class RainfallValidationThresholdTest extends TestCase
{
    protected RainfallDataService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(RainfallDataService::class);
    }

    protected function buildPayload(string $idData, string $namaData, string $dataType, array $values): array
    {
        return [
            'status' => 'success',
            'data'   => [
                'count'  => 1,
                'result' => [
                    [
                        'id_data'   => $idData,
                        'nama_data' => $namaData,
                        'data_type' => $dataType,
                        'data_unit' => 'Mm',
                        'value'     => $values,
                    ],
                ],
            ],
        ];
    }

    /**
     * 1. Pengujian Ambang Data Bulanan (0 mm, 1.500 mm, 1.631,30 mm, 2.000 mm diterima; > 2.000 mm ditolak).
     */
    public function test_monthly_rainfall_thresholds(): void
    {
        // 0 mm (diterima)
        $p0 = $this->buildPayload('1.03.0008.001', 'Januari', 'variabel', [
            ['year' => '2024', 'value' => '0,00', 'status' => 'tetap'],
        ]);
        $res0 = $this->service->validateQualityGate($p0);
        $this->assertTrue($res0['passed'], '0 mm bulanan harus diterima.');

        // 1.500 mm (diterima)
        $p1500 = $this->buildPayload('1.03.0008.001', 'Januari', 'variabel', [
            ['year' => '2024', 'value' => '1.500,00', 'status' => 'tetap'],
        ]);
        $res1500 = $this->service->validateQualityGate($p1500);
        $this->assertTrue($res1500['passed'], '1.500 mm bulanan harus diterima.');

        // 1.631,30 mm (kasus historis Ringinharjo Desember 2024 - diterima)
        $p1631 = $this->buildPayload('1.03.0008.012', 'Desember', 'variabel', [
            ['year' => '2024', 'value' => '1.631,30', 'status' => 'tetap'],
        ]);
        $res1631 = $this->service->validateQualityGate($p1631);
        $this->assertTrue($res1631['passed'], '1.631,30 mm bulanan harus diterima.');

        // 2.000 mm (ambang batas pas - diterima)
        $p2000 = $this->buildPayload('1.03.0008.002', 'Februari', 'variabel', [
            ['year' => '2024', 'value' => '2.000,00', 'status' => 'tetap'],
        ]);
        $res2000 = $this->service->validateQualityGate($p2000);
        $this->assertTrue($res2000['passed'], '2.000 mm pas bulanan harus diterima.');

        // 2.000,10 mm (melebihi ambang 2.000 mm - ditolak)
        $pOver = $this->buildPayload('1.03.0008.003', 'Maret', 'variabel', [
            ['year' => '2024', 'value' => '2.000,10', 'status' => 'tetap'],
        ]);
        $resOver = $this->service->validateQualityGate($pOver);
        $this->assertFalse($resOver['passed'], '> 2.000 mm bulanan harus ditolak.');
        $this->assertStringContainsString('bulanan', $resOver['reason']);
        $this->assertStringContainsString('> 2000 mm', $resOver['reason']);

        // 2.500 mm (ditolak)
        $p2500 = $this->buildPayload('1.03.0008.004', 'April', 'variabel', [
            ['year' => '2024', 'value' => '2.500,00', 'status' => 'tetap'],
        ]);
        $res2500 = $this->service->validateQualityGate($p2500);
        $this->assertFalse($res2500['passed'], '2.500 mm bulanan harus ditolak.');
    }

    /**
     * 2. Pengujian Ambang Data Tahunan (5.000 mm, 5.594 mm, 7.000 mm diterima; > 7.000 mm ditolak).
     */
    public function test_annual_rainfall_thresholds(): void
    {
        // 5.000 mm (diterima)
        $p5000 = $this->buildPayload('1.03.0015', 'Jumlah curah hujan di stasiun pemantau Gedongan menurut bulan', 'indikator', [
            ['year' => '2022', 'value' => '5.000,00', 'status' => 'tetap'],
        ]);
        $res5000 = $this->service->validateQualityGate($p5000);
        $this->assertTrue($res5000['passed'], '5.000 mm tahunan harus diterima.');

        // 5.594 mm (kasus historis Gedongan 2022 - diterima)
        $p5594 = $this->buildPayload('1.03.0015', 'Jumlah curah hujan di stasiun pemantau Gedongan menurut bulan', 'indikator', [
            ['year' => '2022', 'value' => '5.594,00', 'status' => 'tetap'],
        ]);
        $res5594 = $this->service->validateQualityGate($p5594);
        $this->assertTrue($res5594['passed'], '5.594 mm tahunan harus diterima.');

        // 7.000 mm (ambang batas pas - diterima)
        $p7000 = $this->buildPayload('1.03.0015', 'Jumlah curah hujan di stasiun pemantau Gedongan menurut bulan', 'indikator', [
            ['year' => '2022', 'value' => '7.000,00', 'status' => 'tetap'],
        ]);
        $res7000 = $this->service->validateQualityGate($p7000);
        $this->assertTrue($res7000['passed'], '7.000 mm pas tahunan harus diterima.');

        // 7.000,50 mm (melebihi ambang 7.000 mm - ditolak)
        $pOver = $this->buildPayload('1.03.0015', 'Jumlah curah hujan di stasiun pemantau Gedongan menurut bulan', 'indikator', [
            ['year' => '2022', 'value' => '7.000,50', 'status' => 'tetap'],
        ]);
        $resOver = $this->service->validateQualityGate($pOver);
        $this->assertFalse($resOver['passed'], '> 7.000 mm tahunan harus ditolak.');
        $this->assertStringContainsString('tahunan', $resOver['reason']);
        $this->assertStringContainsString('> 7000 mm', $resOver['reason']);

        // 9.999 mm (ekstrem salah input - ditolak)
        $p9999 = $this->buildPayload('1.03.0015', 'Jumlah curah hujan di stasiun pemantau Gedongan menurut bulan', 'indikator', [
            ['year' => '2022', 'value' => '9.999,00', 'status' => 'tetap'],
        ]);
        $res9999 = $this->service->validateQualityGate($p9999);
        $this->assertFalse($res9999['passed'], '9.999 mm tahunan harus ditolak.');
    }

    /**
     * 3. Pengujian Data Kosong (NULL, 'tidakada'), Nilai Nol (0.00), dan Negatif.
     */
    public function test_missing_zero_and_negative_values(): void
    {
        // NULL / missing observation
        $pMissing = $this->buildPayload('1.03.0008.005', 'Mei', 'variabel', [
            ['year' => '2024', 'value' => 'tidakada', 'status' => 'tidakada'],
            ['year' => '2025', 'value' => 'n/a', 'status' => 'tetap'],
        ]);
        $resMissing = $this->service->validateQualityGate($pMissing);
        $this->assertTrue($resMissing['passed'], 'Nilai missing (tidakada / n/a) harus tetap valid.');

        // Nilai 0.00 tidak boleh terkonversi menjadi NULL
        $numZero = $this->service->parseNumericValue('0,00');
        $this->assertSame(0.0, $numZero);
        $this->assertNotNull($numZero);

        // Parsing nilai missing mengembalikan NULL secara tepat
        $this->assertNull($this->service->parseNumericValue('tidakada'));
        $this->assertNull($this->service->parseNumericValue('n/a'));
        $this->assertNull($this->service->parseNumericValue('-'));

        // Nilai negatif harus ditolak
        $pNegBulanan = $this->buildPayload('1.03.0008.006', 'Juni', 'variabel', [
            ['year' => '2024', 'value' => '-15,00', 'status' => 'tetap'],
        ]);
        $resNeg = $this->service->validateQualityGate($pNegBulanan);
        $this->assertFalse($resNeg['passed'], 'Nilai negatif bulanan harus ditolak.');
        $this->assertStringContainsString('tidak boleh negatif', $resNeg['reason']);

        $pNegTahunan = $this->buildPayload('1.03.0015', 'Jumlah curah hujan di stasiun pemantau Gedongan menurut bulan', 'indikator', [
            ['year' => '2022', 'value' => '-500,00', 'status' => 'tetap'],
        ]);
        $resNegTahunan = $this->service->validateQualityGate($pNegTahunan);
        $this->assertFalse($resNegTahunan['passed'], 'Nilai negatif tahunan harus ditolak.');
        $this->assertStringContainsString('tidak boleh negatif', $resNegTahunan['reason']);
    }

    /**
     * 4. Verifikasi Data Historis Asli (Gedongan 5.594 mm & Ringinharjo 1.631,30 mm).
     */
    public function test_actual_historical_snapshots_pass_quality_gate(): void
    {
        // 1. Gedongan 1_03_0015.json
        $gedonganPath = storage_path('app/rainfall_api_json/1_03_0015.json');
        $this->assertFileExists($gedonganPath);
        $gedonganJson = json_decode(file_get_contents($gedonganPath), true);
        $resGedongan = $this->service->validateQualityGate($gedonganJson);
        $this->assertTrue(
            $resGedongan['passed'],
            'Payload Stasiun Gedongan (termasuk tahun 2022 = 5.594 mm) harus 100% lolos Quality Gate.'
        );

        // 2. Ringinharjo 1_03_0008.json
        $ringinharjoPath = storage_path('app/rainfall_api_json/1_03_0008.json');
        $this->assertFileExists($ringinharjoPath);
        $ringinharjoJson = json_decode(file_get_contents($ringinharjoPath), true);
        $resRinginharjo = $this->service->validateQualityGate($ringinharjoJson);
        $this->assertTrue(
            $resRinginharjo['passed'],
            'Payload Stasiun Ringinharjo (termasuk Desember 2024 = 1.631,30 mm) harus 100% lolos Quality Gate.'
        );

        // 3. Seluruh 22 Berkas Snapshot
        $files = glob(storage_path('app/rainfall_api_json/*.json'));
        $this->assertCount(22, $files);
        foreach ($files as $file) {
            $json = json_decode(file_get_contents($file), true);
            $check = $this->service->validateQualityGate($json);
            $this->assertTrue($check['passed'], 'Snapshot '.basename($file).' harus lolos Quality Gate: '.($check['reason'] ?? ''));
        }
    }

    /**
     * 5. Pengujian Identifikasi Periode: Data tidak dikenal (Unknown) ditolak demi keamanan.
     */
    public function test_unknown_period_item_is_rejected(): void
    {
        // Payload dengan nama_data fiktif yang bukan nama bulan dan bukan indikator resmi
        $pUnknown = $this->buildPayload('UNKNOWN.999', 'Data Temperatur Harian', 'custom_type', [
            ['year' => '2024', 'value' => '25,00', 'status' => 'tetap'],
        ]);

        $resUnknown = $this->service->validateQualityGate($pUnknown);
        $this->assertFalse($resUnknown['passed'], 'Item dengan periode tidak dikenal harus ditolak.');
        $this->assertStringContainsString('tidak dapat diidentifikasi secara valid', $resUnknown['reason']);
    }
}
