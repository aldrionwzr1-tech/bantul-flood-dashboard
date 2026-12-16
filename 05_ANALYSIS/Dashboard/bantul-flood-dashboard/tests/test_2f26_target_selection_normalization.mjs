/**
 * test_2f26_target_selection_normalization.mjs
 * Regresi: pemilihan tahun default scope disimpan sebagai mode otomatis (null).
 */

import assert from 'node:assert';
import fs from 'node:fs';
import { resolveEffectiveTargetYear, resolveSelectedTargetYear } from '../resources/js/utils/settlementTarget.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Target Selection Normalization');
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

it('memilih tahun default scope → mode otomatis (null)', () => {
  assert.strictEqual(resolveSelectedTargetYear('2024', '2024'), null);
  assert.strictEqual(resolveSelectedTargetYear(2024, '2024'), null);
  assert.strictEqual(resolveEffectiveTargetYear(null, '2024'), '2024');
});

it('memilih tahun berbeda → tahun eksplisit disimpan', () => {
  assert.strictEqual(resolveSelectedTargetYear('2023', '2024'), '2023');
  assert.strictEqual(resolveEffectiveTargetYear('2023', '2024'), '2023');
});

it('pilihan kosong → mode otomatis', () => {
  assert.strictEqual(resolveSelectedTargetYear('', '2024'), null);
  assert.strictEqual(resolveSelectedTargetYear(null, '2024'), null);
});

it('perubahan cakupan: default diperbarui hanya dalam mode otomatis', () => {
  // Mode otomatis: target null → ikut default baru.
  assert.strictEqual(resolveEffectiveTargetYear(null, '2023'), '2023');
  // Eksplisit: tidak ditimpa default baru (tanpa fallback diam-diam).
  assert.strictEqual(resolveEffectiveTargetYear('2024', '2023'), '2024');
});

it('Reset mengembalikan mode otomatis', () => {
  const source = fs.readFileSync(new URL('../resources/js/pages/GeospatialView.vue', import.meta.url), 'utf8');
  assert.ok(source.includes('function resetSettlementTargetYear()'));
  assert.ok(source.includes('settlementTargetYear.value = null;'));
});

it('handler memakai normalisasi dan default scope', () => {
  const source = fs.readFileSync(new URL('../resources/js/pages/GeospatialView.vue', import.meta.url), 'utf8');
  const start = source.indexOf('function onSettlementTargetYearChange');
  const block = source.slice(start, start + 260);

  assert.ok(block.includes('resolveSelectedTargetYear(value, settlementScopeDefaultYear.value)'));
});

it('kontrak historis dan modul stasiun tetap utuh', () => {
  const source = fs.readFileSync(new URL('../resources/js/pages/GeospatialView.vue', import.meta.url), 'utf8');
  assert.ok(source.includes('return years.slice(-5);'));
  assert.ok(source.includes('stationFilterKapanewon'));
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN NORMALISASI PILIHAN: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
