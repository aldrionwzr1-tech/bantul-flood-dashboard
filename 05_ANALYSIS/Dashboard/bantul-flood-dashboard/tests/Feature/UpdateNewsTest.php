<?php

namespace Tests\Feature;

use App\Models\UpdateNews;
use App\Services\UpdateNewsService;
use Tests\TestCase;

/**
 * Regresi Tahap P14I.5G: aturan publikasi berita dan endpoint riwayat.
 */
class UpdateNewsTest extends TestCase
{
    private UpdateNewsService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new UpdateNewsService();
    }

    /**
     * @return array<string, mixed>
     */
    private function changes(array $overrides = []): array
    {
        return array_merge([
            'rainfall' => ['count' => 2, 'years' => [2026], 'revised' => 1, 'inserted' => 1],
            'wfs' => ['total' => 0, 'layers' => []],
            'idw' => ['changed' => false, 'tahun' => null, 'status' => 'SKIPPED'],
        ], $overrides);
    }

    public function test_success_with_change_publishes_one_news(): void
    {
        $news = $this->service->publish('cycle_a', 'SUCCESS', $this->changes());

        $this->assertNotNull($news);
        $this->assertSame('SUCCESS', $news->status);
        $this->assertFalse($news->is_partial);
        $this->assertTrue($news->rainfall_changed);
        $this->assertStringContainsString('Curah Hujan', $news->title);
        $this->assertSame(1, UpdateNews::count());
    }

    public function test_success_without_change_publishes_nothing(): void
    {
        $news = $this->service->publish('cycle_b', 'SUCCESS', $this->changes([
            'rainfall' => ['count' => 0],
            'wfs' => ['total' => 0],
            'idw' => ['changed' => false],
        ]));

        $this->assertNull($news);
        $this->assertSame(0, UpdateNews::count());
    }

    public function test_partial_is_labelled_and_only_changed_sources_are_claimed(): void
    {
        $news = $this->service->publish('cycle_c', 'PARTIAL', $this->changes([
            'rainfall' => ['count' => 0],
            'wfs' => ['total' => 3, 'layers' => ['permukiman_kalurahan' => ['inserted' => 1, 'updated' => 2, 'deleted' => 0]]],
        ]));

        $this->assertNotNull($news);
        $this->assertSame('PARTIAL', $news->status);
        $this->assertTrue($news->is_partial);
        $this->assertTrue($news->wfs_changed);
        $this->assertFalse($news->rainfall_changed);
        $this->assertStringContainsString('Sebagian', $news->title);
        $this->assertStringContainsString('WFS', $news->title);
        $this->assertStringNotContainsString('Curah Hujan', $news->title);
    }

    public function test_failed_never_publishes(): void
    {
        $this->assertNull($this->service->publish('cycle_d', 'FAILED', $this->changes()));
        $this->assertSame(0, UpdateNews::count());
    }

    public function test_retry_is_idempotent(): void
    {
        $this->service->publish('cycle_e', 'SUCCESS', $this->changes());
        $this->service->publish('cycle_e', 'SUCCESS', $this->changes());

        $this->assertSame(1, UpdateNews::count());
    }

    public function test_completed_at_uses_wib(): void
    {
        $news = $this->service->publish('cycle_f', 'SUCCESS', $this->changes(), '2026-12-11 10:00:00');

        $this->assertNotNull($news);
        $this->assertSame('+07:00', $news->completed_at->format('P'));
        $this->assertSame('2026-12-11 10:00:00', $news->completed_at->format('Y-m-d H:i:s'));
    }

    public function test_idw_change_is_not_published_as_news(): void
    {
        $idwOnly = $this->service->publish('cycle_g', 'SUCCESS', $this->changes([
            'rainfall' => ['count' => 0],
            'idw' => ['changed' => true, 'tahun' => 2025, 'status' => 'SUCCESS', 'baris_baru' => 0, 'baris_berubah' => 4, 'baris_hilang' => 0],
        ]));
        $this->assertNull($idwOnly);

        $withRain = $this->service->publish('cycle_g2', 'SUCCESS', $this->changes([
            'rainfall' => ['count' => 2],
            'idw' => ['changed' => true, 'tahun' => 2025, 'status' => 'SUCCESS', 'baris_baru' => 0, 'baris_berubah' => 4, 'baris_hilang' => 0],
        ]));
        $this->assertNotNull($withRain);
        $this->assertFalse((bool) $withRain->idw_changed);
        $this->assertArrayNotHasKey('idw', $withRain->details);
    }

    public function test_api_returns_newest_first_and_paginated(): void
    {
        foreach (['2026-12-09 08:00:00', '2026-12-10 08:00:00', '2026-12-11 08:00:00'] as $i => $at) {
            UpdateNews::create([
                'cycle_id' => 'cycle_api_'.$i,
                'status' => 'SUCCESS',
                'is_partial' => false,
                'completed_at' => $at,
                'published_at' => $at,
                'title' => 'Berita '.$i,
                'summary' => 'ringkasan',
                'rainfall_changed' => true,
                'details' => ['rainfall' => ['count' => 1]],
            ]);
        }

        $first = $this->getJson('/api/update-news?limit=2')->assertStatus(200)->json();
        $this->assertSame(3, $first['total']);
        $this->assertCount(2, $first['data']);
        $this->assertSame('cycle_api_2', $first['data'][0]['cycle_id']);
        $this->assertSame('cycle_api_1', $first['data'][1]['cycle_id']);
        $this->assertStringEndsWith('+07:00', $first['data'][0]['completed_at']);

        $second = $this->getJson('/api/update-news?limit=2&offset=2')->assertStatus(200)->json();
        $this->assertCount(1, $second['data']);
        $this->assertSame('cycle_api_0', $second['data'][0]['cycle_id']);
    }

    public function test_api_does_not_expose_idw_metadata(): void
    {
        UpdateNews::create([
            'cycle_id' => 'cycle_api_idw',
            'status' => 'SUCCESS',
            'is_partial' => false,
            'completed_at' => '2026-12-11 10:00:00',
            'published_at' => '2026-12-11 10:01:00',
            'title' => 'Pembaruan Data Berhasil: Curah Hujan, WFS',
            'summary' => 'ringkasan',
            'rainfall_changed' => true,
            'wfs_changed' => true,
            'idw_changed' => true,
            'details' => [
                'rainfall' => ['count' => 2],
                'wfs' => ['total' => 3],
                'idw' => ['changed' => true, 'baris_berubah' => 4],
            ],
        ]);

        $item = $this->getJson('/api/update-news')->assertStatus(200)->json('data.0');

        $this->assertArrayNotHasKey('idw_changed', $item);
        $this->assertArrayNotHasKey('idw', $item['details']);
        $this->assertSame(2, $item['details']['rainfall']['count']);
        $this->assertSame(3, $item['details']['wfs']['total']);

        // Kolom histori tetap ada di database.
        $this->assertTrue((bool) UpdateNews::where('cycle_id', 'cycle_api_idw')->first()->idw_changed);
    }
}
