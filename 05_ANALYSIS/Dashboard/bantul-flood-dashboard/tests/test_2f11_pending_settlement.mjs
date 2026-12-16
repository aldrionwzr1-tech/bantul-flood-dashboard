/**
 * test_2f11_pending_settlement.mjs
 * Regresi Tahap 2F.11: tahun daftar Kapanewon pending harus konsisten.
 */

import assert from 'node:assert';
import fs from 'node:fs';
import { resolvePendingSettlementYear } from '../resources/js/utils/periodMetadata.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Pending Settlement Year (Tahap 2F.11)');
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

const YEARS_2016_2024 = Array.from({ length: 9 }, (_, i) => String(2016 + i));

it('tahun target tanpa data → memakai tahun terbaru yang tersedia', () => {
  assert.strictEqual(resolvePendingSettlementYear('2026', YEARS_2016_2024, '2024'), '2024');
});

it('tahun target tersedia → tetap memakai tahun target', () => {
  assert.strictEqual(resolvePendingSettlementYear('2023', YEARS_2016_2024, '2024'), '2023');
});

it('tahun target kosong → memakai tahun terbaru', () => {
  assert.strictEqual(resolvePendingSettlementYear('', YEARS_2016_2024, '2024'), '2024');
});

it('tidak ada data permukiman → string kosong', () => {
  assert.strictEqual(resolvePendingSettlementYear('2026', [], '2024'), '');
  assert.strictEqual(resolvePendingSettlementYear('', [], ''), '');
});

it('tahun terbaru yang tidak ada pada daftar tidak dipaksakan', () => {
  assert.strictEqual(resolvePendingSettlementYear('2026', ['2020', '2021'], '2024'), '');
});

it('AnalyticsView memakai tahun pending yang konsisten pada filter dan narasi', () => {
  const source = fs.readFileSync(
    new URL('../resources/js/pages/AnalyticsView.vue', import.meta.url),
    'utf8'
  );

  assert.ok(source.includes('resolvePendingSettlementYear('));
  assert.ok(source.includes("String(r.tahun) === String(pendingSettlementYear)"));

  const start = source.indexOf('const pendingSettlementYear');
  const end = source.indexOf('const settlementTrendRange', start);
  const block = source.slice(start, end);
  assert.ok(! block.includes('idwYear'), 'Tahun curah hujan tidak boleh dipakai untuk pending permukiman.');
  assert.ok(block.includes('latestSettlementYear.value'));

  assert.ok(source.includes('${pendingSettlementYear}: ${pendingSettlementKap.length} Kapanewon belum tersedia'));
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN PENDING SETTLEMENT: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
