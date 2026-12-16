/**
 * test_2b_empty_payloads.mjs
 * Regresi Tahap 2B: helper permukiman harus aman untuk payload kosong
 * atau field yang tidak tersedia.
 */

import assert from 'node:assert';
import {
  computeCountySettlementSummary,
  extractPartialYearsFromRecords,
  extractSettlementYears,
  findSettlementRow,
  formatPeriodRange,
  getLatestYear,
  getPeakAnnualRainfall,
  hasValidSettlementValue,
  resolveSettlementTargetYear,
  summarizeSettlementYear
} from '../resources/js/utils/periodMetadata.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Empty Payload Safety (Tahap 2B)');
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

it('extractSettlementYears({}, {}, {}) → []', () => {
  assert.deepStrictEqual(extractSettlementYears({}, {}, {}), []);
});

it('getLatestYear([]) dan formatPeriodRange([]) tidak melempar error', () => {
  assert.strictEqual(getLatestYear([]), '');
  assert.strictEqual(getLatestYear(null, 'Belum tersedia'), 'Belum tersedia');
  assert.strictEqual(formatPeriodRange([]), 'Belum tersedia');
});

it('summarizeSettlementYear([]) mengembalikan hasil kosong yang aman', () => {
  const res = summarizeSettlementYear([], '2024', 17);
  assert.strictEqual(res.validCount, 0);
  assert.strictEqual(res.totalCount, 17);
  assert.strictEqual(res.sumHa, 0);
  assert.strictEqual(res.hasData, false);
  assert.deepStrictEqual(res.validNames, []);
});

it('summarizeSettlementYear dengan nilai kosong tidak dihitung nol', () => {
  const res = summarizeSettlementYear(
    [{ tahun: '2024', wilayah: 'A', luas_permukiman_raw: '' }],
    '2024',
    17
  );
  assert.strictEqual(res.validCount, 0);
  assert.strictEqual(res.sumHa, 0);
  assert.strictEqual(res.hasData, false);
});

it('summarizeSettlementYear(undefined) tidak melempar error', () => {
  const res = summarizeSettlementYear(undefined, '2024');
  assert.strictEqual(res.validCount, 0);
  assert.strictEqual(res.totalCount, 0);
  assert.strictEqual(res.hasData, false);
});

it('computeCountySettlementSummary tanpa data → empty-state', () => {
  const res = computeCountySettlementSummary([], [], 'all', '');
  assert.strictEqual(res.hasData, false);
  assert.strictEqual(res.sumHa, null);
  assert.strictEqual(res.sub, 'Data belum tersedia');
});

it('findSettlementRow([]) → null; hasValidSettlementValue(undefined) → false', () => {
  assert.strictEqual(findSettlementRow([], { tahun: '2024', wilayah: 'X' }), null);
  assert.strictEqual(hasValidSettlementValue(undefined), false);
  assert.strictEqual(hasValidSettlementValue(null), false);
});

it('resolveSettlementTargetYear tanpa tahun → string kosong', () => {
  assert.strictEqual(resolveSettlementTargetYear('all', ''), '');
  assert.strictEqual(resolveSettlementTargetYear(null, undefined), '');
});

it('extractPartialYearsFromRecords([], {}) → []', () => {
  assert.deepStrictEqual(extractPartialYearsFromRecords([], {}), []);
  assert.deepStrictEqual(extractPartialYearsFromRecords(null, null), []);
});

it('getPeakAnnualRainfall untuk payload kosong → null', () => {
  assert.strictEqual(getPeakAnnualRainfall({ annual: [] }), null);
  assert.strictEqual(getPeakAnnualRainfall({}), null);
  assert.strictEqual(getPeakAnnualRainfall(null), null);
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN EMPTY PAYLOAD: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
