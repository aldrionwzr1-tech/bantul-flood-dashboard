/**
 * test_2f24b_year_options.mjs
 * Regresi Tahap 2F.24B: anotasi opsi dropdown berbasis cakupan.
 */

import assert from 'node:assert';
import fs from 'node:fs';
import { buildSettlementYearOptions, resolveEffectiveTargetYear } from '../resources/js/utils/settlementTarget.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Scope-aware Year Options (Tahap 2F.24B)');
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
const dataYears = ['2022', '2023', '2024'];

it('opsi tahun tersedia pada cakupan tidak dianotasi', () => {
  const options = buildSettlementYearOptions({ dataYears, longRows: rows, scopeKapanewon: KAPS });
  assert.strictEqual(options.find((o) => o.value === '2023').label, '2023');
  assert.strictEqual(options.find((o) => o.value === '2023').availableInScope, true);
});

it('opsi tahun tidak tersedia pada cakupan diberi anotasi', () => {
  const options = buildSettlementYearOptions({ dataYears, longRows: rows, scopeKapanewon: ['Kap14'] });
  assert.strictEqual(options.find((o) => o.value === '2024').label, '2024 (Tidak tersedia pada cakupan)');
  assert.strictEqual(options.find((o) => o.value === '2024').availableInScope, false);
});

it('anotasi berubah ketika cakupan berubah', () => {
  const before = buildSettlementYearOptions({ dataYears, longRows: rows, scopeKapanewon: KAPS });
  const after = buildSettlementYearOptions({ dataYears, longRows: rows, scopeKapanewon: ['Kap14'] });

  assert.strictEqual(before.find((o) => o.value === '2024').availableInScope, true);
  assert.strictEqual(after.find((o) => o.value === '2024').availableInScope, false);
});

it('seluruh tahun global tetap ada di dropdown', () => {
  const options = buildSettlementYearOptions({ dataYears, longRows: rows, scopeKapanewon: [] });
  assert.deepStrictEqual(options.map((o) => o.value), ['2022', '2023', '2024']);
  assert.ok(options.every((o) => o.label.startsWith(o.value)));
});

it('pilihan eksplisit dan Reset tidak berubah perilakunya', () => {
  assert.strictEqual(resolveEffectiveTargetYear('2024', '2023'), '2024');

  const source = fs.readFileSync(new URL('../resources/js/pages/GeospatialView.vue', import.meta.url), 'utf8');
  assert.ok(source.includes('settlementTargetYear.value = null;'));
  assert.strictEqual((source.match(/settlementTargetYear\.value\s*=/g) ?? []).length, 2);
});

it('opsi beranotasi tetap dapat dipilih (tidak disabled)', () => {
  const source = fs.readFileSync(new URL('../resources/js/pages/GeospatialView.vue', import.meta.url), 'utf8');
  const option = source.slice(source.indexOf('v-for="y in settlementYearOptions"'), source.indexOf('v-for="y in settlementYearOptions"') + 160);
  assert.ok(! option.includes(':disabled'));
});

it('kontrak historis dan modul stasiun tetap utuh', () => {
  const source = fs.readFileSync(new URL('../resources/js/pages/GeospatialView.vue', import.meta.url), 'utf8');
  assert.ok(source.includes('return years.slice(-5);'));
  assert.ok(source.includes('stationFilterKapanewon'));
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN OPSI TAHUN: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
