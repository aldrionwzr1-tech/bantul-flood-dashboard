/**
 * test_2f24a_year_normalization.mjs
 * Regresi Tahap 2F.24A: normalisasi tipe tahun permukiman.
 */

import assert from 'node:assert';
import fs from 'node:fs';
import {
  classifyTargetYearAvailability,
  extractSettlementDataYears,
  normalizeSettlementYear,
  resolveEffectiveTargetYear,
  resolveScopeDefaultYear,
  resolveTargetSelectValue
} from '../resources/js/utils/settlementTarget.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Year Normalization (Tahap 2F.24A)');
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

const KAPS = Array.from({ length: 17 }, (_, i) => `Kap${i + 1}`);
const rows = [
  ...KAPS.map((k) => ({ tahun: 2023, wilayah: k, luas_permukiman_raw: '10' })),
  ...KAPS.slice(0, 13).map((k) => ({ tahun: '2024', wilayah: k, luas_permukiman_raw: '20' }))
];

it('normalizeSettlementYear menghasilkan string konsisten', () => {
  assert.strictEqual(normalizeSettlementYear(2024), '2024');
  assert.strictEqual(normalizeSettlementYear('2024'), '2024');
  assert.strictEqual(normalizeSettlementYear(null), '');
  assert.strictEqual(normalizeSettlementYear(''), '');
  assert.strictEqual(normalizeSettlementYear('abc'), '');
  assert.strictEqual(normalizeSettlementYear(2024.5), '');
  assert.strictEqual(normalizeSettlementYear(0), '');
});

it('settlementDataYears selalu string', () => {
  const years = extractSettlementDataYears(rows);
  assert.deepStrictEqual(years, ['2023', '2024']);
  assert.ok(years.every((year) => typeof year === 'string'));
});

it('sorting kronologis, bukan leksikografis', () => {
  const mixed = [
    { tahun: 2024, wilayah: 'A', luas_permukiman_raw: '1' },
    { tahun: 999, wilayah: 'A', luas_permukiman_raw: '1' },
    { tahun: 1000, wilayah: 'A', luas_permukiman_raw: '1' }
  ];
  assert.deepStrictEqual(extractSettlementDataYears(mixed), ['999', '1000', '2024']);
});

it('perbandingan tahun eksplisit dan daftar tahun tidak bergantung tipe', () => {
  assert.strictEqual(
    classifyTargetYearAvailability({ explicitYear: 2024, dataYears: ['2024'], longRows: rows, scopeKapanewon: KAPS }),
    'AVAILABLE'
  );
  assert.strictEqual(
    classifyTargetYearAvailability({ explicitYear: '2024', dataYears: [2024], longRows: rows, scopeKapanewon: KAPS }),
    'AVAILABLE'
  );
});

it('seluruh klasifikasi availability tetap konsisten', () => {
  assert.strictEqual(classifyTargetYearAvailability({ explicitYear: null, dataYears: ['2024'], longRows: rows, scopeKapanewon: KAPS }), 'DEFAULT');
  assert.strictEqual(classifyTargetYearAvailability({ explicitYear: '2023', dataYears: ['2023', '2024'], longRows: rows, scopeKapanewon: KAPS }), 'AVAILABLE');
  assert.strictEqual(classifyTargetYearAvailability({ explicitYear: '2025', dataYears: ['2023', '2024'], longRows: rows, scopeKapanewon: KAPS }), 'UNAVAILABLE_GLOBAL');
  assert.strictEqual(classifyTargetYearAvailability({ explicitYear: '2024', dataYears: ['2023', '2024'], longRows: rows, scopeKapanewon: ['Kap14'] }), 'UNAVAILABLE_SCOPE');
});

it('default scope dan pilihan eksplisit tetap benar', () => {
  assert.strictEqual(resolveScopeDefaultYear(rows, KAPS), '2024');
  assert.strictEqual(resolveScopeDefaultYear(rows, ['Kap14']), '2023');
  assert.strictEqual(resolveEffectiveTargetYear(null, '2024'), '2024');
  assert.strictEqual(resolveEffectiveTargetYear('2023', '2024'), '2023');
});

it('binding dropdown memakai string tervalidasi', () => {
  assert.strictEqual(resolveTargetSelectValue('UNAVAILABLE_GLOBAL', '2025'), '');
  assert.strictEqual(resolveTargetSelectValue('AVAILABLE', '2023'), '2023');

  const source = fs.readFileSync(new URL('../resources/js/pages/GeospatialView.vue', import.meta.url), 'utf8');
  assert.ok(source.includes(':value="settlementSelectValue"'));
  assert.ok(source.includes('v-for="y in settlementYearOptions"'));
});

it('kontrak historis dan modul stasiun tetap utuh', () => {
  const source = fs.readFileSync(new URL('../resources/js/pages/GeospatialView.vue', import.meta.url), 'utf8');
  assert.ok(source.includes('return years.slice(-5);'));
  assert.ok(source.includes('stationFilterKapanewon'));
  assert.ok(source.includes('const settlementLocalScope = computed('));
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN NORMALISASI TAHUN: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
