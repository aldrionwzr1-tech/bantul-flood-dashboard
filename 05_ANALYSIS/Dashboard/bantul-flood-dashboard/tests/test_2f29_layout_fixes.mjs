/**
 * test_2f29_layout_fixes.mjs
 * Regresi: KPI risiko, label batang curah hujan, filter horizontal, hero responsif.
 */

import assert from 'node:assert';
import fs from 'node:fs';
import { buildRiskAnalysisStats } from '../resources/js/utils/riskAnalysisStats.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Dashboard Layout & Data Fixes');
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

it('KPI risiko memakai stats lokal dan tidak undefined', () => {
  const source = read('../resources/js/pages/FloodRiskView.vue');

  assert.ok(! source.includes('props.riskAnalysisStats'), 'Tidak boleh mengakses prop yang sudah dihapus.');
  assert.ok((source.match(/const stats = riskAnalysisStats\.value;/g) ?? []).length >= 2);
  assert.ok(source.includes("const riskAnalysisStats = computed(() => buildRiskAnalysisStats(localRiskRecords.value));"));
  assert.ok(source.includes('[riskAnalysisStats, isDarkMode]'));

  const stats = buildRiskAnalysisStats([
    { desa: 'Bantul', kecamatan: 'Bantul', skor_trisk: 3, trisk: 5 },
    { desa: 'Sedayu', kecamatan: 'Sedayu', skor_trisk: 1, trisk: 2 }
  ]);
  assert.strictEqual(stats.hasData, true);
  assert.strictEqual(stats.totalRecords, 2);
  assert.ok(stats.distribution.tinggi.count >= 1);
});

it('grafik curah hujan Beranda memakai label batang pada setiap batang', () => {
  const source = read('../resources/js/pages/HomeView.vue');

  assert.ok(source.includes("import { createBarLabelsPlugin } from '../utils/chartDataLabels.js';"));
  const start = source.indexOf('function renderRainfallTrendChart()');
  const end = source.indexOf("replaceChart('settlement-trend-chart'");
  const block = source.slice(start, end);

  assert.ok(/replaceChart\('rainfall-trend-chart'[\s\S]{0,300}type: 'bar'/.test(block));
  assert.ok(block.includes('createBarLabelsPlugin('));
  assert.ok(block.includes("id: 'rainfallAnnualBarLabels'"));
});

it('filter Permukiman tersusun horizontal dan responsif', () => {
  const source = read('../resources/js/pages/GeospatialView.vue');

  assert.ok(source.includes('settlement-filter-bar'));
  const settlementBlock = source.slice(
    source.indexOf('aria-label="Filter lokal Permukiman Rawan"'),
    source.indexOf('Alert jika Data Tidak Tersedia')
  );
  assert.strictEqual((settlementBlock.match(/class="settlement-filter-field"/g) ?? []).length, 3);
  assert.ok(source.includes('v-model="settlementFilterKapanewon"'));
  assert.ok(source.includes('v-model="settlementFilterKalurahan"'));
  assert.ok(source.includes(':value="settlementSelectValue"'));
  assert.ok(source.includes('.settlement-filter-bar {'));
  assert.ok(source.includes('grid-template-columns: repeat(3, minmax(150px, 1fr)) auto;'));
  assert.ok(source.includes('@media (max-width: 900px)'));
  assert.ok(source.includes('@media (max-width: 560px)'));
});

it('hero Permukiman tidak terpotong dan judul dapat membungkus wajar', () => {
  const source = read('../resources/js/components/PageHero.vue');

  assert.ok(source.includes('max-height: none;'));
  assert.ok(source.includes('flex-wrap: wrap;'));
  assert.ok(source.includes('min-width: 0;'));
  assert.ok(source.includes('overflow-wrap: break-word;'));
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN LAYOUT: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
