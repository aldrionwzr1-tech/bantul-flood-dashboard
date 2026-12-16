/**
 * test_2f25_settlement_value_validation.mjs
 * Regresi Tahap 2F.25: satu aturan validitas nilai settlement di tiga helper.
 */

import assert from 'node:assert';
import {
  extractSettlementDataYears,
  hasSettlementDataForYear,
  resolveScopeDefaultYear
} from '../resources/js/utils/settlementTarget.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Settlement Value Validation (Tahap 2F.25)');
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

const cases = [
  { label: 'null', value: null, valid: false },
  { label: 'undefined', value: undefined, valid: false },
  { label: 'string kosong', value: '', valid: false },
  { label: 'non-numerik', value: 'abc', valid: false },
  { label: 'nol numerik', value: 0, valid: true },
  { label: 'negatif', value: -5, valid: true },
  { label: 'angka valid', value: 12.5, valid: true }
];

for (const item of cases) {
  it(`nilai ${item.label} → ${item.valid ? 'valid' : 'tidak valid'} pada tiga helper`, () => {
    const rows = [{ tahun: 2024, wilayah: 'Kap1', luas_permukiman_raw: item.value }];

    assert.deepStrictEqual(
      extractSettlementDataYears(rows),
      item.valid ? ['2024'] : [],
      'extractSettlementDataYears'
    );
    assert.strictEqual(
      resolveScopeDefaultYear(rows, ['Kap1']),
      item.valid ? '2024' : '',
      'resolveScopeDefaultYear'
    );
    assert.strictEqual(
      hasSettlementDataForYear(rows, '2024', ['Kap1']),
      item.valid,
      'hasSettlementDataForYear'
    );
  });
}

it('ketiga helper konsisten pada campuran nilai', () => {
  const rows = [
    { tahun: 2024, wilayah: 'Kap1', luas_permukiman_raw: null },
    { tahun: 2024, wilayah: 'Kap2', luas_permukiman_raw: '' },
    { tahun: 2024, wilayah: 'Kap3', luas_permukiman_raw: 'abc' },
    { tahun: 2024, wilayah: 'Kap4', luas_permukiman_raw: 0 }
  ];

  assert.deepStrictEqual(extractSettlementDataYears(rows), ['2024']);
  assert.strictEqual(resolveScopeDefaultYear(rows, ['Kap4']), '2024');
  assert.strictEqual(hasSettlementDataForYear(rows, '2024', ['Kap1']), false);
  assert.strictEqual(hasSettlementDataForYear(rows, '2024', ['Kap4']), true);
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN VALIDASI NILAI: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
