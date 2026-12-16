/**
 * test_5_3b5a_analytics_year.mjs
 * Regresi Tahap 5.3B5A: konsistensi tahun permukiman AnalyticsView.
 */

import assert from 'node:assert';
import {
  findSettlementRow,
  hasValidSettlementValue,
  resolveSettlementTargetYear
} from '../resources/js/utils/periodMetadata.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Analytics Settlement Year (Tahap 5.3B5A)');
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

const longKap = [
  { tahun: '2023', wilayah: 'Bantul', luas_permukiman_raw: '100.00' },
  { tahun: '2024', wilayah: 'Bantul', luas_permukiman_raw: '120.00' },
  { tahun: '2024', wilayah: 'Sedayu', luas_permukiman_raw: '' },
  { tahun: '2025', wilayah: 'Bantul', luas_permukiman_raw: '130.00' },
  { tahun: '2025', wilayah: 'Sedayu', luas_permukiman_raw: '0' }
];

it('tahun terbaru tersedia → dipakai', () => {
  assert.strictEqual(resolveSettlementTargetYear('all', '2025'), '2025');
});

it('tahun terpilih dihormati', () => {
  assert.strictEqual(resolveSettlementTargetYear('2023', '2025'), '2023');
});

it('tahun terpilih yang belum tersedia tidak jatuh ke tahun terbaru', () => {
  assert.strictEqual(resolveSettlementTargetYear('2026', '2025'), '2026');
});

it('tidak ada data sama sekali → string kosong, bukan tebakan 2024', () => {
  assert.strictEqual(resolveSettlementTargetYear('all', ''), '');
  assert.strictEqual(resolveSettlementTargetYear(null, ''), '');
});

it('beberapa tahun: baris diambil sesuai tahun, bukan baris pertama', () => {
  assert.strictEqual(findSettlementRow(longKap, { tahun: '2023', wilayah: 'Bantul' }).luas_permukiman_raw, '100.00');
  assert.strictEqual(findSettlementRow(longKap, { tahun: '2025', wilayah: 'Bantul' }).luas_permukiman_raw, '130.00');
});

it('tahun tidak ada → null (empty-state), tidak mengambil tahun lain', () => {
  assert.strictEqual(findSettlementRow(longKap, { tahun: '2026', wilayah: 'Bantul' }), null);
  assert.strictEqual(findSettlementRow(longKap, { tahun: '', wilayah: 'Bantul' }), null);
});

it('wilayah tidak cocok → null', () => {
  assert.strictEqual(findSettlementRow(longKap, { tahun: '2025', wilayah: 'Pleret' }), null);
});

it('nilai kosong tidak valid, tetapi nol valid tetap dihitung', () => {
  const empty = findSettlementRow(longKap, { tahun: '2024', wilayah: 'Sedayu' });
  assert.ok(empty);
  assert.strictEqual(hasValidSettlementValue(empty), false);

  const zero = findSettlementRow(longKap, { tahun: '2025', wilayah: 'Sedayu' });
  assert.ok(zero);
  assert.strictEqual(hasValidSettlementValue(zero), true, 'Nol adalah nilai observasi valid.');

  assert.strictEqual(hasValidSettlementValue(findSettlementRow(longKap, { tahun: '2024', wilayah: 'Bantul' })), true);
  assert.strictEqual(hasValidSettlementValue(null), false);
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN TAHUN ANALYTICS: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
