<?php

namespace App\Services;

/**
 * Parser data curah hujan dari halaman statistik Satu Data Bantul.
 *
 * Halaman menyematkan objek JavaScript `dataFromPHP` (JSON) berisi 13 item:
 * 1 indikator + 12 variabel bulanan. Setiap item memiliki tiga slot nilai
 * (first/second/third) dan field `s` berisi tiga tahun, mis. "2024 - 2025 - 2026".
 * Tahun dipetakan secara dinamis berdasarkan urutan pada `s`.
 */
class PortalRainfallService
{
    public const PARSER_VERSION = 'v1';

    private const MONTHS = [
        'januari' => 1,
        'februari' => 2,
        'maret' => 3,
        'april' => 4,
        'mei' => 5,
        'juni' => 6,
        'juli' => 7,
        'agustus' => 8,
        'september' => 9,
        'oktober' => 10,
        'november' => 11,
        'desember' => 12,
    ];

    /**
     * @return array{
     *   ok: bool,
     *   errors: array<int, string>,
     *   years: array<int, int>,
     *   item_count: int,
     *   indicator: ?array<string, mixed>,
     *   months: array<int, array<string, mixed>>
     * }
     */
    public function parseHtml(string $html, string $expectedIdData = ''): array
    {
        $errors = [];

        $json = $this->extractDataFromPhp($html);
        if ($json === null) {
            return $this->result(['HTML tidak memuat dataFromPHP.'], [], 0, null, []);
        }

        $items = json_decode($json, true);
        if (! is_array($items)) {
            return $this->result(['JSON dataFromPHP tidak valid: '.json_last_error_msg().'.'], [], 0, null, []);
        }

        $itemCount = count($items);
        if ($itemCount !== 13) {
            $errors[] = "Jumlah item harus 13 (1 indikator + 12 bulan), ditemukan {$itemCount}.";
        }

        $indicator = null;
        $monthly = [];
        $yearSets = [];

        foreach ($items as $index => $item) {
            if (! is_array($item)) {
                $errors[] = "Item #{$index} bukan objek.";
                continue;
            }

            $type = strtolower((string) ($item['data_type'] ?? ''));
            $isIndicator = $index === 0 || $type === 'indikator';
            $label = $isIndicator ? 'indikator' : (string) ($item['data_name'] ?? "item#{$index}");

            $mapped = $this->mapItem($item, $label, $errors);
            if ($mapped['years'] !== []) {
                $yearSets[] = $mapped['years'];
            }

            if ($isIndicator) {
                if ($indicator !== null) {
                    $errors[] = 'Ditemukan lebih dari satu item indikator.';
                }
                $indicator = $mapped;
                continue;
            }

            $monthName = (string) ($item['data_name'] ?? '');
            $month = self::MONTHS[strtolower(trim($monthName))] ?? null;
            if ($month === null) {
                $errors[] = "Nama bulan tidak dikenal: '{$monthName}'.";
                continue;
            }
            if (isset($monthly[$month])) {
                $errors[] = "Bulan duplikat: {$monthName}.";
                continue;
            }
            $monthly[$month] = ['bulan' => $month, 'bulan_nama' => $monthName] + $mapped;
        }

        $missingMonths = array_values(array_diff(range(1, 12), array_keys($monthly)));
        if ($missingMonths !== []) {
            $errors[] = 'Bulan hilang: '.implode(', ', $missingMonths).'.';
        }

        $years = $yearSets[0] ?? [];
        foreach ($yearSets as $set) {
            if ($set !== $years) {
                $errors[] = 'Tahun pada item tidak konsisten antar-baris.';
                break;
            }
        }
        if ($years !== [] && count($years) !== 3) {
            $errors[] = 'Field s harus memuat tepat 3 tahun, ditemukan '.count($years).'.';
        }

        if ($expectedIdData !== '' && $indicator !== null) {
            $actual = (string) ($indicator['data_id'] ?? '');
            if ($actual !== $expectedIdData && ! str_starts_with($actual, $expectedIdData.'.')) {
                $errors[] = "Indikator halaman ({$actual}) tidak sesuai dengan yang diharapkan ({$expectedIdData}).";
            }
        }

        ksort($monthly);

        return $this->result($errors, $years, $itemCount, $indicator, array_values($monthly));
    }

    /**
     * @param  array<int, string>  $errors
     */
    private function result(array $errors, array $years, int $itemCount, ?array $indicator, array $months): array
    {
        return [
            'ok' => $errors === [],
            'errors' => $errors,
            'years' => $years,
            'item_count' => $itemCount,
            'indicator' => $indicator,
            'months' => $months,
        ];
    }

    /**
     * @param  array<int, string>  $errors
     * @return array{years: array<int, int>, data_id: string, data_name: string, values: array<int, array<string, mixed>>}
     */
    private function mapItem(array $item, string $label, array &$errors): array
    {
        $years = $this->parseYears((string) ($item['s'] ?? ''));
        if (count($years) !== 3) {
            $errors[] = "{$label}: field s harus memuat 3 tahun, ditemukan '".($item['s'] ?? '')."'.";
        }

        $values = [];
        foreach (['first', 'second', 'third'] as $index => $slot) {
            $year = $years[$index] ?? null;
            if ($year === null) {
                continue;
            }

            $valueKey = $slot.'_value';
            if (! array_key_exists($valueKey, $item)) {
                $errors[] = "{$label}: slot {$valueKey} tidak ditemukan.";
                continue;
            }

            $normalized = $this->normalizeValue($item[$valueKey]);
            if (! $normalized['ok']) {
                $errors[] = "{$label}: nilai {$valueKey} bukan numerik/null.";
                continue;
            }

            $statusRaw = $item[$slot.'_data_st'] ?? null;
            $values[$year] = [
                'nilai' => $normalized['nilai'],
                'is_missing' => $normalized['is_missing'],
                'is_zero' => $normalized['is_zero'],
                'status_raw' => $statusRaw !== null ? (string) $statusRaw : null,
                'status_normalized' => $this->normalizeStatus($statusRaw),
            ];
        }

        return [
            'years' => $years,
            'data_id' => (string) ($item['data_id'] ?? ''),
            'data_name' => (string) ($item['data_name'] ?? ''),
            'values' => $values,
        ];
    }

    /**
     * @return array{ok: bool, nilai: ?float, is_missing: bool, is_zero: bool}
     */
    public function normalizeValue(mixed $value): array
    {
        if ($value === null) {
            return ['ok' => true, 'nilai' => null, 'is_missing' => true, 'is_zero' => false];
        }
        if (is_int($value) || is_float($value)) {
            $nilai = (float) $value;

            return ['ok' => true, 'nilai' => $nilai, 'is_missing' => false, 'is_zero' => $nilai === 0.0];
        }
        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed === '' || strtolower($trimmed) === 'n/a') {
                return ['ok' => true, 'nilai' => null, 'is_missing' => true, 'is_zero' => false];
            }
            if (is_numeric($trimmed)) {
                $nilai = (float) $trimmed;

                return ['ok' => true, 'nilai' => $nilai, 'is_missing' => false, 'is_zero' => $nilai === 0.0];
            }
        }

        return ['ok' => false, 'nilai' => null, 'is_missing' => false, 'is_zero' => false];
    }

    public function normalizeStatus(?string $raw): ?string
    {
        return $raw === null ? null : strtolower(trim($raw));
    }

    /**
     * @return array<int, int>
     */
    public function parseYears(string $range): array
    {
        preg_match_all('/\d{4}/', $range, $matches);
        $years = array_values(array_unique(array_map('intval', $matches[0] ?? [])));
        sort($years);

        return $years;
    }

    /**
     * Mengambil literal array dataFromPHP dengan pemindaian kurung seimbang.
     */
    public function extractDataFromPhp(string $html): ?string
    {
        if (! preg_match('/dataFromPHP\s*=\s*/', $html, $m, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        $assignPos = $m[0][1] + strlen($m[0][0]);
        $start = strpos($html, '[', $assignPos);
        if ($start === false) {
            return null;
        }

        $depth = 0;
        $inString = false;
        $quote = '';
        $escaped = false;
        $length = strlen($html);

        for ($i = $start; $i < $length; $i++) {
            $char = $html[$i];
            if ($inString) {
                if ($escaped) {
                    $escaped = false;
                } elseif ($char === '\\') {
                    $escaped = true;
                } elseif ($char === $quote) {
                    $inString = false;
                }
                continue;
            }
            if ($char === '"' || $char === "'") {
                $inString = true;
                $quote = $char;
                continue;
            }
            if ($char === '[') {
                $depth++;
            } elseif ($char === ']') {
                $depth--;
                if ($depth === 0) {
                    return substr($html, $start, $i - $start + 1);
                }
            }
        }

        return null;
    }
}
