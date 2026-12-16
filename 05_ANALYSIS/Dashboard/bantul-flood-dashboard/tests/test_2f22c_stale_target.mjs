/**
 * test_2f22c_stale_target.mjs
 * Regresi Tahap 2F.22C: penanganan tahun target basi.
 */

import assert from 'node:assert';
import fs from 'node:fs';
import {
  buildSettlementTargetSummary,
  classifyTargetYearAvailability,
  hasSettlementDataForYear,
  resolveEffectiveTargetYear,
  resolveTargetSelectValue
} from '../resources/js/utils/settlementTarget.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Stale Target Year (Tahap 2F.22C)');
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
  ...KAPS.map((k) => ({ tahun: '2023', wilayah: k, luas_permukiman_raw: '10' })),
  ...KAPS.slice(0, 13).map((k) => ({ tahun: '2024', wilayah: k, luas_permukiman_raw: '20' }))
];
const dataYears = ['2023', '2024'];

it('default (belum dipilih) diklasifikasikan DEFAULT', () => {
  assert.strictEqual(classifyTargetYearAvailability({ explicitYear: null, dataYears, longRows: rows, scopeKapanewon: KAPS }), 'DEFAULT');
  assert.strictEqual(classifyTargetYearAvailability({ explicitYear: '', dataYears, longRows: rows, scopeKapanewon: KAPS }), 'DEFAULT');
});

it('tahun eksplisit hilang dari settlementDataYears → UNAVAILABLE_GLOBAL', () => {
  assert.strictEqual(classifyTargetYearAvailability({ explicitYear: '2025', dataYears, longRows: rows, scopeKapanewon: KAPS }), 'UNAVAILABLE_GLOBAL');
});

it('tahun tersedia global tetapi tidak ada pada cakupan → UNAVAILABLE_SCOPE', () => {
  assert.strictEqual(classifyTargetYearAvailability({ explicitYear: '2024', dataYears, longRows: rows, scopeKapanewon: ['Kap14'] }), 'UNAVAILABLE_SCOPE');
  assert.strictEqual(classifyTargetYearAvailability({ explicitYear: '2023', dataYears, longRows: rows, scopeKapanewon: ['Kap14'] }), 'AVAILABLE');
});

it('hasSettlementDataForYear membedakan ada/tidak pada scope', () => {
  assert.strictEqual(hasSettlementDataForYear(rows, '2024', ['Kap1']), true);
  assert.strictEqual(hasSettlementDataForYear(rows, '2024', ['Kap14']), false);
  assert.strictEqual(hasSettlementDataForYear(rows, '2019', KAPS), false);
  assert.strictEqual(hasSettlementDataForYear(rows, '2024', []), false);
});

it('dropdown tidak menampilkan tahun basi sebagai nilai aktif', () => {
  assert.strictEqual(resolveTargetSelectValue('UNAVAILABLE_GLOBAL', '2025'), '');
  assert.strictEqual(resolveTargetSelectValue('UNAVAILABLE_SCOPE', '2024'), '2024');
  assert.strictEqual(resolveTargetSelectValue('AVAILABLE', '2023'), '2023');
});

it('pilihan eksplisit valid tetap dipertahankan', () => {
  assert.strictEqual(resolveEffectiveTargetYear('2023', '2024'), '2023');
});

it('tidak ada fallback diam-diam saat tahun eksplisit tidak berdata', () => {
  const effective = resolveEffectiveTargetYear('2025', '2024');
  assert.strictEqual(effective, '2025');

  const summary = buildSettlementTargetSummary({ longRows: rows, targetYear: effective, latestYear: '2024', scopeKapanewon: KAPS });
  assert.strictEqual(summary.tahun, '2025');
  assert.strictEqual(summary.status, 'NO_DATA');
  assert.strictEqual(summary.sumHa, null);
});

it('peringatan dan Reset Tahun tersedia', () => {
  const source = fs.readFileSync(new URL('../resources/js/pages/GeospatialView.vue', import.meta.url), 'utf8');

  assert.ok(source.includes("settlementTargetAvailability === 'UNAVAILABLE_GLOBAL'"));
  assert.ok(source.includes("settlementTargetAvailability === 'UNAVAILABLE_SCOPE'"));
  assert.ok(source.includes('tidak tersedia pada sumber. Pilih tahun lain atau Reset Tahun.'));
  assert.ok(source.includes('@click="resetSettlementTargetYear"'));
  assert.ok(source.includes('settlementTargetYear.value = null;'));
});

it('select memakai nilai yang sudah divalidasi', () => {
  const source = fs.readFileSync(new URL('../resources/js/pages/GeospatialView.vue', import.meta.url), 'utf8');
  assert.ok(source.includes(':value="settlementSelectValue"'));
});

it('perubahan data tidak menulis target secara diam-diam', () => {
  const source = fs.readFileSync(new URL('../resources/js/pages/GeospatialView.vue', import.meta.url), 'utf8');
  const assignments = source.match(/settlementTargetYear\.value\s*=/g) ?? [];

  assert.strictEqual(assignments.length, 2, `Ditemukan ${assignments.length} assignment.`);
});

it('kontrak historis dan modul stasiun tetap utuh', () => {
  const source = fs.readFileSync(new URL('../resources/js/pages/GeospatialView.vue', import.meta.url), 'utf8');
  assert.ok(source.includes('return years.slice(-5);'));
  assert.ok(source.includes('stationFilterKapanewon'));
  assert.ok(source.includes('const settlementLocalScope = computed('));
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN TAHUN BASI: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
