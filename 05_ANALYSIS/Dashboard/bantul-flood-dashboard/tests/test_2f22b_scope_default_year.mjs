/**
 * test_2f22b_scope_default_year.mjs
 * Regresi Tahap 2F.22B: default tahun target berbasis cakupan.
 */

import assert from 'node:assert';
import fs from 'node:fs';
import {
  buildSettlementTargetSummary,
  resolveEffectiveTargetYear,
  resolveScopeDefaultYear
} from '../resources/js/utils/settlementTarget.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Scope Default Year (Tahap 2F.22B)');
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
  ...KAPS.slice(0, 13).map((k) => ({ tahun: '2024', wilayah: k, luas_permukiman_raw: '20' })),
  { tahun: '2019', wilayah: 'Kap1', luas_permukiman_raw: null }
];

it('default kabupaten = 2024', () => {
  assert.strictEqual(resolveScopeDefaultYear(rows, KAPS), '2024');
});

it('Kapanewon tanpa data 2024 memilih tahun valid terbaru pada cakupannya', () => {
  assert.strictEqual(resolveScopeDefaultYear(rows, ['Kap14']), '2023');
  assert.strictEqual(resolveScopeDefaultYear(rows, ['Kap1']), '2024');
});

it('Kalurahan mengikuti Kapanewon induk (scope Kapanewon yang sama)', () => {
  // Scope untuk Kalurahan di Kap14 adalah ['Kap14'].
  assert.strictEqual(resolveScopeDefaultYear(rows, ['Kap14']), '2023');
});

it('scope tanpa data → string kosong, bukan tahun tebakan', () => {
  assert.strictEqual(resolveScopeDefaultYear(rows, ['KapX']), '');
  assert.strictEqual(resolveScopeDefaultYear(rows, []), '');
  assert.strictEqual(resolveScopeDefaultYear([], KAPS), '');
});

it('perubahan filter memperbarui default hanya jika belum ada pilihan eksplisit', () => {
  assert.strictEqual(resolveEffectiveTargetYear(null, '2024'), '2024');
  assert.strictEqual(resolveEffectiveTargetYear(null, '2023'), '2023');
  assert.strictEqual(resolveEffectiveTargetYear('2024', '2023'), '2024', 'Pilihan eksplisit tidak boleh ditimpa.');
});

it('pilihan eksplisit tetap dipertahankan meski tidak valid (NO_DATA)', () => {
  const effective = resolveEffectiveTargetYear('2025', '2024');
  assert.strictEqual(effective, '2025');

  const summary = buildSettlementTargetSummary({ longRows: rows, targetYear: effective, latestYear: '2024', scopeKapanewon: KAPS });
  assert.strictEqual(summary.status, 'NO_DATA');
  assert.strictEqual(summary.tahun, '2025');
  assert.strictEqual(summary.sumHa, null);
});

it('scope tanpa data menghasilkan NO_DATA', () => {
  const summary = buildSettlementTargetSummary({ longRows: rows, targetYear: '2024', latestYear: '2024', scopeKapanewon: ['KapX'] });
  assert.strictEqual(summary.status, 'NO_DATA');
  assert.strictEqual(summary.totalCount, 1);
  assert.strictEqual(summary.sumHa, null);
});

it('Reset mengembalikan ke default scope (state null, bukan tahun tersimpan)', () => {
  const source = fs.readFileSync(new URL('../resources/js/pages/GeospatialView.vue', import.meta.url), 'utf8');
  assert.ok(source.includes('settlementTargetYear.value = null;'));
  assert.ok(source.includes('const settlementScopeDefaultYear = computed('));
  assert.ok(source.includes('resolveEffectiveTargetYear(settlementTargetYear.value, settlementScopeDefaultYear.value)'));
});

it('tidak ada penulisan tahun target saat filter wilayah berubah', () => {
  const source = fs.readFileSync(new URL('../resources/js/pages/GeospatialView.vue', import.meta.url), 'utf8');
  const assignments = source.match(/settlementTargetYear\.value\s*=/g) ?? [];

  // Hanya reset (= null) dan handler dropdown eksplisit.
  assert.strictEqual(assignments.length, 2, `Ditemukan ${assignments.length} assignment.`);
  assert.ok(! source.includes('watch(settlementFilterKapanewon'), 'Tidak boleh ada watcher yang menulis target.');
});

it('kontrak historis dan modul stasiun tetap utuh', () => {
  const source = fs.readFileSync(new URL('../resources/js/pages/GeospatialView.vue', import.meta.url), 'utf8');
  assert.ok(source.includes('return years.slice(-5);'));
  assert.ok(source.includes('stationFilterKapanewon'));
  assert.ok(source.includes('const settlementLocalScope = computed('));
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN DEFAULT SCOPE: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
