<?php

namespace Tests\Unit;

use App\Services\PortalRainfallService;
use Tests\TestCase;

/**
 * Regresi Tahap P14C: parser dataFromPHP halaman statistik Satu Data Bantul.
 */
class PortalRainfallParserTest extends TestCase
{
    private PortalRainfallService $service;

    private string $validHtml;

    private string $dynamicHtml;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new PortalRainfallService();
        $this->validHtml = (string) file_get_contents(base_path('tests/fixtures/portal_html/valid_2024_2025_2026.html'));
        $this->dynamicHtml = (string) file_get_contents(base_path('tests/fixtures/portal_html/dynamic_years_2025_2026_2027.html'));
    }

    private function mutateValid(callable $mutator): string
    {
        preg_match('/dataFromPHP\s*=\s*(\[.*?\]);/s', $this->validHtml, $m);
        $items = json_decode($m[1], true);
        $items = $mutator($items);

        return str_replace($m[1], json_encode($items, JSON_UNESCAPED_UNICODE), $this->validHtml);
    }

    private function monthItem(array $items, int $monthIndex1Based): array
    {
        return $items[$monthIndex1Based];
    }

    public function test_valid_html_with_12_months_parses(): void
    {
        $res = $this->service->parseHtml($this->validHtml, '1.03.0013');

        $this->assertTrue($res['ok'], implode(' | ', $res['errors']));
        $this->assertSame(13, $res['item_count']);
        $this->assertSame([2024, 2025, 2026], $res['years']);
        $this->assertCount(12, $res['months']);
        $this->assertSame(range(1, 12), array_column($res['months'], 'bulan'));
        $this->assertSame('1.03.0013', $res['indicator']['data_id']);
    }

    public function test_partial_2026_null_is_missing_not_zero(): void
    {
        $res = $this->service->parseHtml($this->validHtml);
        $november = $res['months'][10];

        $this->assertSame(11, $november['bulan']);
        $this->assertTrue($november['values'][2026]['is_missing']);
        $this->assertFalse($november['values'][2026]['is_zero']);
        $this->assertNull($november['values'][2026]['nilai']);

        $this->assertFalse($res['months'][9]['values'][2026]['is_missing']);
        $this->assertEqualsWithDelta(10.8, $res['months'][9]['values'][2026]['nilai'], 0.0001);
    }

    public function test_valid_zero_is_not_missing(): void
    {
        $res = $this->service->parseHtml($this->validHtml);
        $juli = $res['months'][6];

        $this->assertSame(7, $juli['bulan']);
        $this->assertFalse($juli['values'][2026]['is_missing']);
        $this->assertTrue($juli['values'][2026]['is_zero']);
        $this->assertEqualsWithDelta(0.0, $juli['values'][2026]['nilai'], 0.0001);
    }

    public function test_years_are_mapped_dynamically_from_field_s(): void
    {
        $res = $this->service->parseHtml($this->dynamicHtml);

        $this->assertTrue($res['ok'], implode(' | ', $res['errors']));
        $this->assertSame([2025, 2026, 2027], $res['years']);

        $januari = $res['months'][0];
        $this->assertEqualsWithDelta(1.0, $januari['values'][2025]['nilai'], 0.0001);
        $this->assertEqualsWithDelta(2.0, $januari['values'][2026]['nilai'], 0.0001);
        $this->assertEqualsWithDelta(3.0, $januari['values'][2027]['nilai'], 0.0001);
    }

    public function test_changed_year_structure_is_rejected(): void
    {
        $html = $this->mutateValid(function (array $items): array {
            $items[0]['s'] = '2024 - 2025';

            return $items;
        });

        $res = $this->service->parseHtml($html);

        $this->assertFalse($res['ok']);
        $this->assertNotEmpty(array_filter($res['errors'], fn (string $e): bool => str_contains($e, '3 tahun') || str_contains($e, 'tidak konsisten')));
    }

    public function test_duplicate_month_is_rejected(): void
    {
        $html = $this->mutateValid(function (array $items): array {
            $items[2]['data_name'] = 'Januari';

            return $items;
        });

        $res = $this->service->parseHtml($html);

        $this->assertFalse($res['ok']);
        $this->assertNotEmpty(array_filter($res['errors'], fn (string $e): bool => str_contains($e, 'duplikat')));
        $this->assertNotEmpty(array_filter($res['errors'], fn (string $e): bool => str_contains($e, 'Bulan hilang')));
    }

    public function test_missing_month_is_rejected(): void
    {
        $html = $this->mutateValid(function (array $items): array {
            array_splice($items, 5, 1); // hapus Mei

            return $items;
        });

        $res = $this->service->parseHtml($html);

        $this->assertFalse($res['ok']);
        $this->assertNotEmpty(array_filter($res['errors'], fn (string $e): bool => str_contains($e, 'Bulan hilang')));
    }

    public function test_broken_json_is_rejected(): void
    {
        $html = (string) file_get_contents(base_path('tests/fixtures/portal_html/broken_json.html'));
        $res = $this->service->parseHtml($html);

        $this->assertFalse($res['ok']);
        $this->assertNotEmpty(array_filter($res['errors'], fn (string $e): bool => str_contains($e, 'JSON')));
    }

    public function test_html_without_data_from_php_is_rejected(): void
    {
        $html = (string) file_get_contents(base_path('tests/fixtures/portal_html/no_data_from_php.html'));
        $res = $this->service->parseHtml($html);

        $this->assertFalse($res['ok']);
        $this->assertSame(['HTML tidak memuat dataFromPHP.'], $res['errors']);
    }

    public function test_non_numeric_value_is_rejected(): void
    {
        $html = $this->mutateValid(function (array $items): array {
            $items[1]['third_value'] = 'abc';

            return $items;
        });

        $res = $this->service->parseHtml($html);

        $this->assertFalse($res['ok']);
        $this->assertNotEmpty(array_filter($res['errors'], fn (string $e): bool => str_contains($e, 'bukan numerik')));
    }

    public function test_status_case_is_preserved_and_normalized(): void
    {
        $res = $this->service->parseHtml($this->validHtml);
        $januari = $res['months'][0];

        $this->assertSame('tetap', $januari['values'][2024]['status_raw']);
        $this->assertSame('Tetap', $januari['values'][2025]['status_raw']);
        $this->assertSame('TETAP', $januari['values'][2026]['status_raw']);
        $this->assertSame('tetap', $januari['values'][2024]['status_normalized']);
        $this->assertSame('tetap', $januari['values'][2025]['status_normalized']);
        $this->assertSame('tetap', $januari['values'][2026]['status_normalized']);
    }

    public function test_parser_is_idempotent(): void
    {
        $first = $this->service->parseHtml($this->validHtml);
        $second = $this->service->parseHtml($this->validHtml);

        $this->assertSame($first, $second);
    }

    public function test_expected_indicator_mismatch_is_rejected(): void
    {
        $res = $this->service->parseHtml($this->validHtml, '9.29.0002');

        $this->assertFalse($res['ok']);
        $this->assertNotEmpty(array_filter($res['errors'], fn (string $e): bool => str_contains($e, 'tidak sesuai')));
    }

    public function test_na_string_is_treated_as_missing(): void
    {
        $normalized = $this->service->normalizeValue('n/a');
        $this->assertTrue($normalized['ok']);
        $this->assertTrue($normalized['is_missing']);
        $this->assertFalse($normalized['is_zero']);
    }
}
