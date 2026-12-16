/**
 * test_2g12_news_actualization.mjs
 * Regresi: aktualitas berita seluruh sumber (periode, sync, status).
 */

import assert from 'node:assert';
import fs from 'node:fs';
import {
  describeNewsSources,
  formatLatestPeriodLabel,
  formatSyncTime,
  groupDataSourceStatus,
  isVerifiedChangeNews,
  latestSyncTime,
  latestYearFromPeriod,
  summarizeLatestDataPeriods,
  summarizeSourceHealth
} from '../resources/js/utils/dataNews.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: News Actualization (2G.12)');
console.log('══════════════════════════════════════════════════════════════════\n');

let passed = 0;
let failed = 0;

function it(name, fn) {
  try {
    fn();
    console.log(`  ✅ PASS  ${name}`);
    passed++;
  } catch (err) {
    console.error(`  ❌ FAIL  ${name}:`, err.message);
    failed++;
  }
}

const dataSources = [
  { source_name: 'Satu Data Bantul - Curah Hujan', status: 'SUCCESS', last_success: '2026-12-12 10:00:00', stored_period: '2021–2025', record_count: 1430 },
  { source_name: 'WFS Geoportal - Permukiman Rawan (Kalurahan)', status: 'SUCCESS', last_success: '2026-12-12 09:00:00', stored_period: '2016–2024', record_count: 675, coverage_status: 'SUCCESS' },
  { source_name: 'WFS Geoportal - Permukiman Rawan (Kapanewon)', status: 'NO_SYNC_LOG', stored_period: '2016–2024', record_count: 153, coverage_status: 'PARTIAL' },
  { source_name: 'WFS Geoportal - Risiko Banjir', status: 'NO_SYNC_LOG', record_count: 249, coverage_status: 'STATIC_AVAILABLE' },
  { source_name: 'WFS Geoportal - Stasiun Hujan Spasial', status: 'NO_SYNC_LOG', record_count: 9, coverage_status: 'STATIC_AVAILABLE' },
  { source_name: 'Interpolasi IDW (turunan)', status: 'SUCCESS', last_success: '2026-12-12 11:00:00', stored_period: '2021–2025', record_count: 92 }
];

const grouped = groupDataSourceStatus(dataSources);
const periods = summarizeLatestDataPeriods(grouped);
const health = summarizeSourceHealth(grouped);

it('tahun terbaru diparse dari periode data', () => {
  assert.strictEqual(latestYearFromPeriod('2021–2025'), 2025);
  assert.strictEqual(latestYearFromPeriod('2016–2024'), 2024);
  assert.strictEqual(latestYearFromPeriod(''), null);
  assert.strictEqual(latestYearFromPeriod('Statis'), null);
});

it('periode data terbaru lintas sumber', () => {
  assert.strictEqual(periods.latestYear, 2025);
  assert.deepStrictEqual(periods.sourcesAtLatest, ['Satu Data Bantul API', 'Interpolasi IDW']);
  assert.strictEqual(periods.rows.find((r) => r.key === 'settlement').latestYear, 2024);
});

it('label periode terbaru jelas dan aman saat kosong', () => {
  assert.strictEqual(
    formatLatestPeriodLabel(periods),
    '2025 (Satu Data Bantul API, Interpolasi IDW)'
  );
  assert.strictEqual(formatLatestPeriodLabel({}), 'Periode data belum tersedia');
});

it('waktu sinkronisasi terakhir diambil dari metadata, bukan periode', () => {
  assert.strictEqual(latestSyncTime(grouped), '2026-12-12 11:00:00');
  assert.ok(formatSyncTime(latestSyncTime(grouped)).includes('WIB'));
  assert.notStrictEqual(formatSyncTime(latestSyncTime(grouped)), formatLatestPeriodLabel(periods));
});

it('ringkasan status sumber akurat', () => {
  assert.deepStrictEqual(health, { success: 2, partial: 0, failed: 0, noLog: 3 });
});

it('kegagalan/parsial satu sumber tercermin tanpa mengklaim semua sukses', () => {
  const withFailure = groupDataSourceStatus([
    ...dataSources,
    { source_name: 'WFS Geoportal - Risiko Banjir', status: 'FAILED', record_count: 0 }
  ]);
  const failedHealth = summarizeSourceHealth(withFailure);
  assert.strictEqual(failedHealth.failed, 1);

  const partial = summarizeSourceHealth([{ status: 'SUCCESS' }, { status: 'PARTIAL' }]);
  assert.deepStrictEqual(partial, { success: 1, partial: 1, failed: 0, noLog: 0 });

  const news = { status: 'PARTIAL', rainfall_changed: true, wfs_changed: false, idw_changed: false };
  assert.deepStrictEqual(describeNewsSources(news), ['Satu Data Bantul API']);
});

it('lima sumber data tercakup', () => {
  assert.deepStrictEqual(grouped.map((g) => g.key), ['rainfall', 'risk', 'settlement', 'stations', 'idw']);
});

it('tanpa perubahan: tidak ada berita perubahan, ringkasan kondisi tetap tampil', () => {
  assert.strictEqual(isVerifiedChangeNews({ rainfall_changed: false, wfs_changed: false, idw_changed: false }), false);

  const source = fs.readFileSync(new URL('../resources/js/components/UpdateNewsFeed.vue', import.meta.url), 'utf8');
  assert.ok(source.includes('Belum ada berita perubahan terverifikasi'));
  assert.ok(source.includes('Ringkasan kondisi data terbaru ditampilkan di bawah'));
  assert.ok(source.includes('news-overview-strip'));
  assert.ok(source.includes('source-status-grid'));
});

it('komponen membedakan sync, periode data, dan status; tanpa emoji', () => {
  const source = fs.readFileSync(new URL('../resources/js/components/UpdateNewsFeed.vue', import.meta.url), 'utf8');

  assert.ok(source.includes('Sinkronisasi terakhir'));
  assert.ok(source.includes('Periode data terbaru'));
  assert.ok(source.includes('Status sumber'));
  assert.ok(! /[\u{1F300}-\u{1FAFF}\u{2600}-\u{27BF}]/u.test(source), 'Emoji ditemukan.');
  assert.ok(! source.includes('items.value.push'), 'Metadata tidak boleh diubah menjadi berita dummy.');
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN AKTUALITAS BERITA: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
