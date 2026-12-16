/**
 * test_2g4_rainfall_labels.mjs
 * Regresi: label angka diagram curah halaman utama.
 */

import assert from 'node:assert';
import fs from 'node:fs';
import { createBarLabelsPlugin } from '../resources/js/utils/chartDataLabels.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Rainfall Bar Labels');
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

function makeCtx() {
  const texts = [];
  const rects = [];

  return {
    texts,
    rects,
    font: '',
    fillStyle: '',
    textAlign: '',
    textBaseline: '',
    measureText: (text) => ({ width: String(text).length * 6 }),
    fillText: (text, x, y) => texts.push({ text, x, y }),
    fillRect: (...args) => rects.push(args),
    save() {},
    restore() {}
  };
}

function makeChart(ctx, values, coords) {
  return {
    ctx,
    options: { indexAxis: 'x' },
    data: { datasets: [{ data: values }] },
    chartArea: { top: 0, left: 0, right: 200, bottom: 150 },
    getDatasetMeta: () => ({ visible: true, data: coords })
  };
}

it('label digambar untuk nilai valid, null dilewati, nol tetap tampil', () => {
  const ctx = makeCtx();
  const plugin = createBarLabelsPlugin({ formatter: (v) => `N${v}` });
  const chart = makeChart(
    ctx,
    [12, null, 0],
    [{ x: 100, y: 80 }, { x: 100, y: 60 }, { x: 100, y: 40 }]
  );

  plugin.afterDatasetsDraw(chart);

  assert.deepStrictEqual(ctx.texts.map((t) => t.text), ['N12', 'N0']);
});

it('label di-clamp di dalam chartArea secara horizontal', () => {
  const ctx = makeCtx();
  const plugin = createBarLabelsPlugin({ formatter: (v) => `N${v}` });
  const chart = makeChart(ctx, [12], [{ x: 0, y: 80 }]);

  plugin.afterDatasetsDraw(chart);

  // lebar "N12" = 18 → 18/2 + 2 = 11
  assert.strictEqual(ctx.texts[0].x, 11);
});

it('label tidak keluar dari atas chartArea', () => {
  const ctx = makeCtx();
  const plugin = createBarLabelsPlugin({ formatter: (v) => `N${v}` });
  const chart = makeChart(ctx, [12], [{ x: 100, y: 0 }]);

  plugin.afterDatasetsDraw(chart);

  assert.strictEqual(ctx.texts[0].y, 10);
});

it('konfigurasi diagram curah hujan memakai garis + label + ruang cukup', () => {
  const source = fs.readFileSync(new URL('../resources/js/pages/HomeView.vue', import.meta.url), 'utf8');
  const start = source.indexOf('function renderRainfallTrendChart()');
  const end = source.indexOf("replaceChart('settlement-trend-chart'");
  const block = source.slice(start, end);

  assert.ok(block.includes("type: 'line'"));
  assert.ok(block.includes('createLineLabelsPlugin('));
  assert.ok(block.includes("id: 'homeRainfallLineLabels'"));
  assert.ok(block.includes('padding: { top: 36, right: 16, left: 10 }'));
  assert.ok(block.includes("grace: '20%'"));
  assert.ok(source.includes('<div v-else class="chart-canvas-wrap" style="height: 240px">'));
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN LABEL CURAH HUJAN: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
