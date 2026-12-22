/**
 * test_2g11_latest_data_news.mjs
 * Regresi: Berita Terkini seluruh sumber data.
 */

import assert from 'node:assert';
import fs from 'node:fs';
import { compileTemplate, parse } from '@vue/compiler-sfc';
import {
  combineSourceStatus,
  describeNewsSources,
  formatSyncTime,
  groupDataSourceStatus,
  isMultiSourceNews,
  isVerifiedChangeNews,
  newsDataPeriod,
  sourceStatusLabel
} from '../resources/js/utils/dataNews.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Latest Data News (2G.11)');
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
const byKey = Object.fromEntries(grouped.map((g) => [g.key, g]));

it('empat sumber utama terpetakan', () => {
  assert.deepStrictEqual(grouped.map((g) => g.key), ['rainfall', 'risk', 'settlement', 'stations']);
});

it('permukiman menggabungkan layer Kalurahan dan Kapanewon', () => {
  const s = byKey.settlement;
  assert.strictEqual(s.recordCount, 828);
  assert.strictEqual(s.dataPeriod, '2016–2024');
  assert.deepStrictEqual(s.statuses.sort(), ['NO_SYNC_LOG', 'SUCCESS']);
  assert.strictEqual(s.status, 'NO_SYNC_LOG');
});

it('curah hujan memakai metadata aktual', () => {
  assert.strictEqual(byKey.rainfall.status, 'SUCCESS');
  assert.strictEqual(byKey.rainfall.lastSync, '2026-12-12 10:00:00');
  assert.strictEqual(byKey.rainfall.dataPeriod, '2021–2025');
  assert.strictEqual(byKey.rainfall.recordCount, 1430);
});

it('prioritas status: FAILED > PARTIAL > NO_SYNC_LOG > SUCCESS', () => {
  assert.strictEqual(combineSourceStatus(['SUCCESS', 'FAILED']), 'FAILED');
  assert.strictEqual(combineSourceStatus(['SUCCESS', 'PARTIAL']), 'PARTIAL');
  assert.strictEqual(combineSourceStatus(['SUCCESS']), 'SUCCESS');
  assert.strictEqual(combineSourceStatus(['NO_SYNC_LOG']), 'NO_SYNC_LOG');
  assert.strictEqual(combineSourceStatus([]), 'NO_SYNC_LOG');
});

it('pembaruan per sumber dijelaskan tanpa mengklaim sumber lain', () => {
  assert.deepStrictEqual(describeNewsSources({ rainfall_changed: true }), ['Satu Data Bantul API']);
  assert.deepStrictEqual(describeNewsSources({ wfs_changed: true }), ['GeoServer WFS']);
  assert.deepStrictEqual(describeNewsSources({ idw_changed: true }), []);
});

it('beberapa sumber berubah → berita terpadu', () => {
  const item = { rainfall_changed: true, wfs_changed: true, idw_changed: true };
  assert.strictEqual(describeNewsSources(item).length, 2);
  assert.strictEqual(isMultiSourceNews(item), true);
  assert.strictEqual(isMultiSourceNews({ rainfall_changed: true }), false);
});

it('tidak ada perubahan → tidak ada berita baru', () => {
  const item = { rainfall_changed: false, wfs_changed: false, idw_changed: false };
  assert.deepStrictEqual(describeNewsSources(item), []);
  assert.strictEqual(isVerifiedChangeNews(item), false);
});

it('status ditampilkan sesuai kondisi aktual', () => {
  assert.strictEqual(sourceStatusLabel('SUCCESS'), 'SUCCESS');
  assert.strictEqual(sourceStatusLabel('PARTIAL'), 'PARTIAL');
  assert.strictEqual(sourceStatusLabel('FAILED'), 'FAILED');
  assert.strictEqual(sourceStatusLabel('NO_SYNC_LOG'), 'Belum ada riwayat');
});

it('waktu sinkronisasi dibedakan dari periode data', () => {
  const syncTime = formatSyncTime('2026-12-12T10:00:00+07:00');
  const period = newsDataPeriod({ details: { rainfall: { years: [2021, 2025] } } });

  assert.ok(syncTime.includes('WIB'));
  assert.strictEqual(period, '2021, 2025');
  assert.notStrictEqual(syncTime, period);
  assert.strictEqual(newsDataPeriod({}), '');
});

it('kegagalan satu sumber tidak dinyatakan sebagai seluruh sumber berhasil', () => {
  assert.strictEqual(combineSourceStatus(['SUCCESS', 'FAILED']), 'FAILED');

  const partialNews = { status: 'PARTIAL', rainfall_changed: true, wfs_changed: false, idw_changed: false };
  assert.deepStrictEqual(describeNewsSources(partialNews), ['Satu Data Bantul API']);
});

it('komponen menampilkan berita & status sumber tanpa emoji', () => {
  const source = fs.readFileSync(
    new URL('../resources/js/components/UpdateNewsFeed.vue', import.meta.url),
    'utf8'
  );

  assert.ok(source.includes('Pembaruan Data Terbaru'));
  assert.ok(source.includes('Ringkasan pembaruan dan sinkronisasi dari seluruh sumber data dashboard. Waktu sinkronisasi dan periode data ditampilkan secara terpisah.'));
  assert.ok(source.includes('meta.value?.dataSources'));
  assert.ok(source.includes('groupDataSourceStatus('));
  assert.ok(source.includes('Sinkronisasi:'));
  assert.ok(source.includes('Periode data:'));
  assert.ok(source.includes('source-status-grid'));
  assert.ok(! /[\u{1F300}-\u{1FAFF}\u{2600}-\u{27BF}]/u.test(source), 'Emoji ditemukan.');
});

it('judul dan subtitle baru masuk ke render function (DOM)', () => {
  const source = fs.readFileSync(
    new URL('../resources/js/components/UpdateNewsFeed.vue', import.meta.url),
    'utf8'
  );
  const { descriptor } = parse(source, { filename: 'UpdateNewsFeed.vue' });
  const { code, errors } = compileTemplate({
    source: descriptor.template.content,
    filename: 'UpdateNewsFeed.vue',
    id: 'update-news-test'
  });

  assert.deepStrictEqual(errors, []);
  assert.ok(code.includes('Pembaruan Data Terbaru'));
  assert.ok(
    code.includes(
      'Ringkasan pembaruan dan sinkronisasi dari seluruh sumber data dashboard. Waktu sinkronisasi dan periode data ditampilkan secara terpisah.'
    )
  );
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN BERITA TERKINI: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
