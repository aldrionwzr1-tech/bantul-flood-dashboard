/**
 * test_2f30_layout_polish.mjs
 * Regresi: label batang curah hujan, filter stasiun horizontal, panel filter Analisis.
 */

import assert from 'node:assert';
import fs from 'node:fs';
import { clampLabelX } from '../resources/js/utils/chartMath.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Layout Polish (Tahap 2F.30)');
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

const read = (relative) => fs.readFileSync(new URL(relative, import.meta.url), 'utf8');
const count = (source, needle) => source.split(needle).length - 1;

it('clampLabelX menjaga label tetap di dalam area chart', () => {
  const area = { left: 0, right: 200 };

  assert.strictEqual(clampLabelX(100, 20, area), 100);
  assert.strictEqual(clampLabelX(2, 30, area), 17);
  assert.strictEqual(clampLabelX(198, 30, area), 183);
  assert.strictEqual(clampLabelX(NaN, 30, area), 17);
  assert.strictEqual(clampLabelX(50, 400, area), 202);
});

it('plugin label batang memakai clamp horizontal', () => {
  const source = read('../resources/js/utils/chartDataLabels.js');
  assert.ok(source.includes("import { clampLabelX } from './chartMath.js';"));
  assert.ok(source.includes('const textWidth = ctx.measureText(label).width;'));
  assert.ok(source.includes('const xPos = clampLabelX(bar.x, textWidth, chartArea);'));
});

it('konfigurasi label curah hujan Beranda tidak terpotong', () => {
  const source = read('../resources/js/pages/HomeView.vue');
  const start = source.indexOf('function renderRainfallTrendChart()');
  const end = source.indexOf("replaceChart('settlement-trend-chart'");
  const block = source.slice(start, end);

  assert.ok(block.includes('createLineLabelsPlugin('));
  assert.ok(block.includes('padding: { top: 36, right: 16, left: 10 }'));
  assert.ok(block.includes("grace: '20%'"));
  assert.ok(/replaceChart\('rainfall-trend-chart'[\s\S]{0,300}type: 'line'/.test(block));
});

it('filter stasiun tersusun horizontal dan responsif', () => {
  const source = read('../resources/js/pages/GeospatialView.vue');
  const stationBlock = source.slice(source.indexOf('Filter lokal Stasiun Hujan'), source.indexOf('Alert jika Kalurahan dipilih'));

  assert.ok(source.includes('class="card-container settlement-filter-bar is-two-col"'));
  assert.strictEqual(count(stationBlock, 'class="settlement-filter-field"'), 2);
  assert.ok(stationBlock.includes('stationFilterKapanewon'));
  assert.ok(stationBlock.includes('stationFilterKalurahan'));
  assert.ok(stationBlock.includes('resetStationLocalFilters'));

  assert.ok(source.includes('.settlement-filter-bar.is-two-col {'));
  assert.ok(source.includes('grid-template-columns: repeat(2, minmax(150px, 1fr)) auto;'));
  assert.ok(source.includes('@media (max-width: 900px)'));
  assert.ok(source.includes('@media (max-width: 560px)'));
});

it('hanya ada satu panel filter pada halaman Analisis Data', () => {
  const analytics = read('../resources/js/pages/AnalyticsView.vue');
  const app = read('../resources/js/components/DashboardApp.vue');

  assert.strictEqual(count(analytics, 'class="card-container quality-filter-card"'), 1);
  assert.strictEqual(count(analytics, 'aria-label="Filter lokal Analisis Data"'), 0);
  assert.ok(/<div v-if="activeView === 'overview'" class="global-filter-inner">/.test(app));
});

it('filter atas Analisis memengaruhi seluruh komponen analisis', () => {
  const source = read('../resources/js/pages/AnalyticsView.vue');

  assert.ok(source.includes("analysisFilterKapanewon.value === 'all'"));
  assert.ok(source.includes('resolveSettlementTargetYear(analysisFilterYear.value, latestSettlementYear.value)'));
  assert.ok(source.includes('matchedRainRows.find(r => String(r.tahun) === analysisFilterYear.value)'));
  assert.ok(count(source, 'analysisFilterYear') >= 5);
  assert.ok(count(source, 'analysisFilterKapanewon') >= 3);
  assert.ok(count(source, 'analysisFilterKalurahan') >= 3);
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN LAYOUT 2F.30: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
