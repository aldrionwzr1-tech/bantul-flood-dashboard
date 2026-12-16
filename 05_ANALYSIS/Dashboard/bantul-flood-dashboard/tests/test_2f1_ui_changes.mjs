/**
 * test_2f1_ui_changes.mjs
 * Regresi Tahap 2F.1: total stacked bar, tahun terbaru, dan target permukiman.
 */

import assert from 'node:assert';
import fs from 'node:fs';
import { computeStackTotals } from '../resources/js/utils/chartMath.js';
import {
  extractAllAvailableYears,
  extractRainfallYears,
  getLatestYear,
  resolveSettlementTargetYear
} from '../resources/js/utils/periodMetadata.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: UI Changes (Tahap 2F.1)');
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

const datasets = [
  { data: [1, 2] },
  { data: [3, null] },
  { data: [0, 4] }
];

it('computeStackTotals menjumlahkan seluruh dataset per indeks', () => {
  assert.strictEqual(computeStackTotals(datasets, 0), 4);
  assert.strictEqual(computeStackTotals(datasets, 1), 6);
});

it('computeStackTotals aman untuk data kosong', () => {
  assert.strictEqual(computeStackTotals([], 0), 0);
  assert.strictEqual(computeStackTotals([{ data: [] }], 0), 0);
  assert.strictEqual(computeStackTotals(null, 0), 0);
});

it('tahun curah hujan terbaru = 2025 bila 2026 belum tersedia', () => {
  const sources = {
    rainfallRecords: [
      { tahun: 2024, curah_hujan_mm: 10 },
      { tahun: 2025, curah_hujan_mm: 20 }
    ]
  };
  const analytics = { annual: [{ tahun: 2024 }, { tahun: 2025 }] };

  assert.deepStrictEqual(extractRainfallYears(sources, analytics), ['2024', '2025']);
  assert.strictEqual(getLatestYear(['2024', '2025']), '2025');

  const all = extractAllAvailableYears(sources, analytics, {});
  assert.strictEqual(all[0], '2025');
  assert.ok(! all.includes('2026'), 'Tidak boleh ada 2026 sintetis.');
});

it('tahun terbaru mengikuti data bila 2026 benar-benar tersedia', () => {
  const sources = {
    rainfallRecords: [
      { tahun: 2025, curah_hujan_mm: 20 },
      { tahun: 2026, curah_hujan_mm: 25 }
    ]
  };
  assert.strictEqual(extractAllAvailableYears(sources, {}, {})[0], '2026');
});

it('permukiman memakai tahun terbaru yang tersedia (2024)', () => {
  assert.strictEqual(resolveSettlementTargetYear('all', '2024'), '2024');
  assert.strictEqual(resolveSettlementTargetYear('all', ''), '');
});

it('metrik hero Kelengkapan Data dihapus, perhitungan internal dipertahankan', () => {
  const source = fs.readFileSync(new URL('../resources/js/pages/RainfallView.vue', import.meta.url), 'utf8');

  assert.ok(! source.includes("label: 'Kelengkapan Data'"), 'Metrik hero Kelengkapan Data masih ada.');
  assert.ok(! source.includes('>Kelengkapan Data<'), 'Label kartu Kelengkapan Data masih ada.');
  assert.ok(source.includes('overallCompleteness'), 'Perhitungan overallCompleteness harus dipertahankan.');
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN UI 2F.1: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
