/**
 * test_2f6_settlement_chart.mjs
 * Regresi Tahap 2F.6: rumus like-for-like dan konfigurasi label diagram permukiman.
 */

import assert from 'node:assert';
import fs from 'node:fs';
import { computeLikeForLikePct } from '../resources/js/utils/chartMath.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Settlement Combo Chart (Tahap 2F.6)');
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

const map = (entries) => new Map(Object.entries(entries));

it('like-for-like: peta identik menghasilkan 0%', () => {
  assert.strictEqual(computeLikeForLikePct(map({ a: 100, b: 50 }), map({ a: 100, b: 50 })), 0);
});

it('like-for-like: hanya wilayah yang ada di kedua tahun dihitung', () => {
  const prev = map({ a: 100, b: 50 });
  const cur = map({ a: 120, b: 60, c: 999 });
  // common = a,b -> (180-150)/150 = 20%
  assert.strictEqual(computeLikeForLikePct(prev, cur), 20);
});

it('like-for-like: tanpa wilayah bersama atau pembagi nol → null', () => {
  assert.strictEqual(computeLikeForLikePct(map({ a: 1 }), map({ b: 2 })), null);
  assert.strictEqual(computeLikeForLikePct(map({ a: 0 }), map({ a: 5 })), null);
  assert.strictEqual(computeLikeForLikePct(null, map({ a: 1 })), null);
});

it('kasus 2023→2024: 684,00 ha (13 wilayah sama) → 956,57 ha = +39,8%', () => {
  const prev = map({ total: 684.0 });
  const cur = map({ total: 956.57 });
  assert.strictEqual(computeLikeForLikePct(prev, cur), 39.8);
});

it('diagram kini batang luas saja tanpa garis persentase', () => {
  const source = fs.readFileSync(
    new URL('../resources/js/pages/GeospatialView.vue', import.meta.url),
    'utf8'
  );
  const start = source.indexOf('function renderSettlementComboChart()');
  const end = source.indexOf('\nfunction ', start + 10);
  const chart = source.slice(start, end);

  assert.ok(chart.includes("type: 'bar'"));
  assert.ok(! chart.includes("type: 'line'"));
  assert.ok(! chart.includes("yAxisID: 'y1'"));
  assert.ok(! chart.includes('Perubahan (%)'));
  assert.ok(! chart.includes('lineData'));
  assert.ok(chart.includes('legend: { display: false }'));
  assert.ok(chart.includes('responsive: true'));
  assert.ok(chart.includes('maintainAspectRatio: false'));
  assert.ok(chart.includes('padding: { top: 40 }'));
  assert.ok(chart.includes('settlementChartCoverage.value ='));
});

it('template menampilkan cakupan per tahun dan catatan 2024', () => {
  const source = fs.readFileSync(
    new URL('../resources/js/pages/GeospatialView.vue', import.meta.url),
    'utf8'
  );
  assert.ok(source.includes('v-for="row in settlementChartCoverage"'));
  assert.ok(source.includes('{{ row.covered }}/{{ row.expected }}'));
  assert.ok(source.includes('tidak sepenuhnya sebanding'));
  assert.ok(source.includes('Kapanewon belum memiliki data'));
  assert.ok(source.includes('bukan tren kenaikan/penurunan aktual'));
});

it('label batang selalu di atas batang dengan latar pill', () => {
  const source = fs.readFileSync(
    new URL('../resources/js/utils/chartDataLabels.js', import.meta.url),
    'utf8'
  );
  const start = source.indexOf('export function createComboLabelsPlugin');
  const block = source.slice(start, start + 3500);

  assert.ok(block.includes("barPosition = 'above'"));
  assert.ok(block.includes('barPosition !=='));
  assert.ok(block.includes('yAbove'));
  assert.ok(block.includes('fillRect'));
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN DIAGRAM PERMUKIMAN: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
