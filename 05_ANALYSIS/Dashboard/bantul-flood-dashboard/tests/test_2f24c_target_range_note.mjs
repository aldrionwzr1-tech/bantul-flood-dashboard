/**
 * test_2f24c_target_range_note.mjs
 * Regresi Tahap 2F.24C: catatan tahun target di luar rentang historis.
 */

import assert from 'node:assert';
import fs from 'node:fs';
import { buildTargetOutsideRangeNote } from '../resources/js/utils/settlementTarget.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Target Outside Range Note (Tahap 2F.24C)');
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

const RANGE = ['2020', '2021', '2022', '2023', '2024'];

it('tahun target di dalam rentang → tanpa catatan', () => {
  assert.strictEqual(buildTargetOutsideRangeNote('2022', RANGE), '');
  assert.strictEqual(buildTargetOutsideRangeNote('2020', RANGE), '');
  assert.strictEqual(buildTargetOutsideRangeNote('2024', RANGE), '');
});

it('tahun target sebelum rentang → catatan', () => {
  const note = buildTargetOutsideRangeNote('2019', RANGE);
  assert.ok(note.includes('2019'));
  assert.ok(note.includes('2020–2024'));
});

it('tahun target setelah rentang → catatan', () => {
  const note = buildTargetOutsideRangeNote('2025', RANGE);
  assert.ok(note.includes('2025'));
  assert.ok(note.includes('2020–2024'));
});

it('rentang kosong/tidak valid → tanpa catatan', () => {
  assert.strictEqual(buildTargetOutsideRangeNote('2023', []), '');
  assert.strictEqual(buildTargetOutsideRangeNote('2023', ['abc', null, '']), '');
  assert.strictEqual(buildTargetOutsideRangeNote('', RANGE), '');
  assert.strictEqual(buildTargetOutsideRangeNote('abc', RANGE), '');
});

it('rentang tidak terurut tetap dihitung dari min–max', () => {
  const note = buildTargetOutsideRangeNote('2025', ['2024', '2020', '2022']);
  assert.ok(note.includes('2020–2024'));
});

it('catatan reaktif terhadap target dan rentang historis', () => {
  const source = fs.readFileSync(new URL('../resources/js/pages/GeospatialView.vue', import.meta.url), 'utf8');

  assert.ok(source.includes('const settlementTargetOutsideRangeNote = computed('));
  assert.ok(source.includes('settlementEffectiveTargetYear.value'));
  assert.ok(source.includes('settlementDisplayYears.value'));
  assert.ok(source.includes('buildTargetOutsideRangeNote('));
  assert.ok(source.includes('v-if="settlementTargetOutsideRangeNote"'));
});

it('kontrak historis dan modul stasiun tetap utuh', () => {
  const source = fs.readFileSync(new URL('../resources/js/pages/GeospatialView.vue', import.meta.url), 'utf8');
  assert.ok(source.includes('return years.slice(-5);'));
  assert.ok(source.includes('stationFilterKapanewon'));
  assert.ok(source.includes('const settlementLocalScope = computed('));
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN CATATAN RENTANG: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
