/**
 * test_2f5_ui_filters.mjs
 * Regresi Tahap 2F.5: filter mandiri halaman dan penyesuaian visual.
 */

import assert from 'node:assert';
import fs from 'node:fs';
import { buildRiskAnalysisStats } from '../resources/js/utils/riskAnalysisStats.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Local Filters & Visuals (Tahap 2F.5)');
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

const records = [
  { desa: 'Bantul', kecamatan: 'Bantul', skor_trisk: 3, trisk: 5 },
  { desa: 'Ringinharjo', kecamatan: 'Bantul', skor_trisk: 2, trisk: 4 },
  { desa: 'Sedayu', kecamatan: 'Sedayu', skor_trisk: 1, trisk: 2 }
];

it('buildRiskAnalysisStats: agregasi dasar', () => {
  const stats = buildRiskAnalysisStats(records);
  assert.strictEqual(stats.hasData, true);
  assert.strictEqual(stats.totalRecords, 3);
  assert.strictEqual(stats.uniqueKapanewonCount, 2);
  assert.strictEqual(stats.uniqueKalurahanCount, 3);
  assert.strictEqual(stats.topRecordKapanewon.name, 'Bantul');
  assert.strictEqual(stats.topRecordKapanewon.count, 2);
  assert.strictEqual(stats.distribution.tinggi.count, 1);
  assert.strictEqual(stats.distribution.sedang.count, 1);
  assert.strictEqual(stats.distribution.rendah.count, 1);
});

it('buildRiskAnalysisStats: payload kosong aman', () => {
  const stats = buildRiskAnalysisStats([]);
  assert.strictEqual(stats.hasData, false);
  assert.strictEqual(stats.totalRecords, null);
  assert.strictEqual(stats.distribution.tinggi.count, 0);
  assert.deepStrictEqual(stats.kapRankByRecords, []);
});

it('FloodRiskView memakai filter lokal, bukan filter global', () => {
  const source = read('../resources/js/pages/FloodRiskView.vue');
  assert.ok(source.includes('const filterRiskKalurahan = ref('));
  assert.ok(source.includes('riskKalurahanFilterOptions'));
  assert.ok(source.includes('buildRiskAnalysisStats'));
  assert.ok(source.includes('resetRiskLocalFilters'));
  assert.ok(! source.includes('selectedKapanewon'));
  assert.ok(! source.includes('selectedKalurahan'));
});

it('DashboardApp tidak lagi mengirim riskAnalysisStats ke FloodRiskView', () => {
  const source = read('../resources/js/components/DashboardApp.vue');
  assert.strictEqual((source.match(/:risk-analysis-stats=/g) ?? []).length, 2);
  const riskTemplate = source.slice(source.indexOf("activeView === 'risk'"), source.indexOf("activeView === 'rainfall'"));
  assert.ok(! riskTemplate.includes(':risk-analysis-stats'));
});

it('GeospatialView memiliki filter lokal dan memakainya pada tabel & diagram', () => {
  const source = read('../resources/js/pages/GeospatialView.vue');
  assert.ok(source.includes('useSettlementLocalFilters()'));
  assert.ok(source.includes('kapanewon: settlementFilterKapanewon'));
  assert.ok(source.includes('kalurahan: settlementFilterKalurahan'));

  const composable = read('../resources/js/composables/useSettlementLocalFilters.js');
  assert.ok(composable.includes('createRegionFilter('));
  assert.ok(composable.includes("initial: 'all'"));
  assert.ok(source.includes('resetSettlementLocalFilters'));

  const scope = source.slice(source.indexOf('const settlementScopedKapanewon = computed('), source.indexOf('const settlementKapanewonTableRows = computed('));
  assert.ok(scope.includes('settlementFilterKapanewon'));

  const table = source.slice(source.indexOf('const settlementKapanewonTableRows = computed('), source.indexOf('// Kapanewon yang belum memiliki nilai valid'));
  assert.ok(table.includes('settlementScopedKapanewon.value'));

  const chartStart = source.indexOf('function renderSettlementComboChart()');
  const chartEnd = source.indexOf('\nfunction ', chartStart + 10);
  const chart = source.slice(chartStart, chartEnd);
  assert.ok(chart.includes('settlementFilterKalurahan'));
  assert.ok(chart.includes('settlementFilterKapanewon'));
});

it('Beranda memakai pie chart risiko dan bar chart curah hujan', () => {
  const source = read('../resources/js/pages/HomeView.vue');

  const donut = source.slice(source.indexOf('function renderDonutChart()'), source.indexOf('function renderRainfallTrendChart()'));
  assert.ok(donut.includes("type: 'pie'"));
  assert.ok(! donut.includes('cutout:'));

  const rain = source.slice(source.indexOf('function renderRainfallTrendChart()'), source.indexOf("replaceChart('settlement-trend-chart'"));
  assert.ok(/replaceChart\('rainfall-trend-chart'[\s\S]{0,300}type: 'line'/.test(rain));
});

it('RainfallView memakai grid KPI responsif setelah kartu dihapus', () => {
  const source = read('../resources/js/pages/RainfallView.vue');
  assert.ok(source.includes('<style scoped>'));
  assert.ok(source.includes('grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));'));
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN UI 2F.5: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
