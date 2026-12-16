/**
 * test_2g3_stacked_labels.mjs
 * Regresi Tahap 2G.3: label stacked chart bersyarat filter wilayah.
 */

import assert from 'node:assert';
import fs from 'node:fs';
import { resolveStackedLabelMode } from '../resources/js/utils/chartMath.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Conditional Stacked Labels (Tahap 2G.3)');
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

it('tanpa filter wilayah → hanya total', () => {
  assert.strictEqual(resolveStackedLabelMode({}), 'total-only');
  assert.strictEqual(resolveStackedLabelMode({ kapanewon: 'all', kalurahan: 'all' }), 'total-only');
});

it('filter Kapanewon aktif → label segmen + total', () => {
  assert.strictEqual(resolveStackedLabelMode({ kapanewon: 'Bantul', kalurahan: 'all' }), 'full');
});

it('filter Kalurahan aktif → label segmen + total', () => {
  assert.strictEqual(resolveStackedLabelMode({ kapanewon: 'all', kalurahan: 'Trirenggo' }), 'full');
});

it('reset filter → kembali hanya total', () => {
  assert.strictEqual(resolveStackedLabelMode({ kapanewon: 'all', kalurahan: 'all' }), 'total-only');
});

it('nilai kosong dinormalkan sebagai tanpa filter', () => {
  assert.strictEqual(resolveStackedLabelMode({ kapanewon: null, kalurahan: '' }), 'total-only');
});

it('HomeView memakai mode bersyarat dan tetap menggambar total', () => {
  const source = fs.readFileSync(
    new URL('../resources/js/pages/HomeView.vue', import.meta.url),
    'utf8'
  );

  const start = source.indexOf('function renderKapanewonRiskStackedChart()');
  const end = source.indexOf('function refreshOverviewCharts()');
  const block = source.slice(start, end);

  assert.ok(block.includes('resolveStackedLabelMode('));
  assert.ok(block.includes('kapanewon: selectedKapanewon.value'));
  assert.ok(block.includes('kalurahan: selectedKalurahan.value'));
  assert.ok(block.includes("if (stackedLabelMode !== 'full') return;"));

  const guardIdx = block.indexOf("if (stackedLabelMode !== 'full') return;");
  const segmentIdx = block.indexOf('ctx.fillText(String(val)');
  assert.ok(guardIdx >= 0 && segmentIdx > guardIdx, 'Guard harus sebelum label segmen.');

  // Total tetap digambar.
  assert.ok(block.includes('computeStackTotals(chart.data.datasets, idx)'));

  // Konfigurasi lain tidak berubah.
  assert.ok(block.includes("getRiskColor('Tinggi')"));
  assert.ok(block.includes("getRiskColor('Sedang')"));
  assert.ok(block.includes("getRiskColor('Rendah')"));
  assert.ok(block.includes('legend:'));
});

it('refresh reaktif saat filter berubah', () => {
  const source = fs.readFileSync(
    new URL('../resources/js/pages/HomeView.vue', import.meta.url),
    'utf8'
  );

  assert.ok(source.includes('onFilterChange(handleExternalFilterChange)'));
  const refresh = source.slice(source.indexOf('function refreshOverviewCharts()'), source.indexOf('function refreshOverviewCharts()') + 300);
  assert.ok(refresh.includes('renderKapanewonRiskStackedChart()'));
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN LABEL STACKED: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
