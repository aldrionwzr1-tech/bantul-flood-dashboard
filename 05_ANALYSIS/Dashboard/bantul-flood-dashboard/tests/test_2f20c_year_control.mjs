/**
 * test_2f20c_year_control.mjs
 * Regresi Tahap 2F.20C: kontrol tahun lokal permukiman.
 */

import assert from 'node:assert';
import fs from 'node:fs';
import { buildSettlementTargetSummary, extractSettlementDataYears, settlementStatusLabel } from '../resources/js/utils/settlementTarget.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Settlement Year Control (Tahap 2F.20C)');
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
  ...KAPS.map((k, i) => ({ tahun: '2023', wilayah: k, luas_permukiman_raw: String(i === 16 ? 52 : 53) })),
  ...KAPS.slice(0, 12).map((k) => ({ tahun: '2024', wilayah: k, luas_permukiman_raw: '73' })),
  { tahun: '2024', wilayah: 'Kap13', luas_permukiman_raw: '80.57' },
  ...KAPS.slice(0, 3).map((k) => ({ tahun: '2019', wilayah: k, luas_permukiman_raw: null }))
];
const summary = (year) => buildSettlementTargetSummary({ longRows: rows, targetYear: year, latestYear: '2024', scopeKapanewon: KAPS });

const source = fs.readFileSync(new URL('../resources/js/pages/GeospatialView.vue', import.meta.url), 'utf8');

it('dropdown hanya memakai tahun dengan data valid', () => {
  assert.deepStrictEqual(extractSettlementDataYears(rows), ['2023', '2024']);
  assert.ok(source.includes('v-for="y in settlementYearOptions"'));
  assert.ok(! source.includes('v-for="y in settlementYears"'));
});

it('default tanpa pilihan = tahun terbaru', () => {
  assert.ok(source.includes('resolveEffectiveTargetYear(settlementTargetYear.value, settlementScopeDefaultYear.value)'));
  assert.strictEqual(summary(null).tahun, '2024');
});

it('memilih 2023/2024 memperbarui hero sesuai tahun', () => {
  const s2023 = summary('2023');
  const s2024 = summary('2024');

  assert.strictEqual(s2023.sumHa, 900);
  assert.strictEqual(settlementStatusLabel(s2023.status), 'Lengkap');
  assert.strictEqual(s2024.sumHa, 956.57);
  assert.strictEqual(settlementStatusLabel(s2024.status), 'Sebagian');
  assert.ok(source.includes('settlementTargetSummary.value'));
});

it('reset mengembalikan target ke tahun terbaru', () => {
  assert.ok(source.includes('function resetSettlementTargetYear()'));
  assert.ok(source.includes('settlementTargetYear.value = null;'));
  assert.ok(source.includes('@click="resetSettlementTargetYear"'));
});

it('tahun tanpa data tidak dapat dipilih dan helper tetap NO_DATA', () => {
  assert.ok(! extractSettlementDataYears(rows).includes('2019'));

  const s2019 = summary('2019');
  assert.strictEqual(s2019.status, 'NO_DATA');
  assert.strictEqual(s2019.sumHa, null);
  assert.strictEqual(settlementStatusLabel(s2019.status), 'Tidak tersedia');
});

it('perubahan tahun terhubung ke handler lokal (bukan global)', () => {
  assert.ok(source.includes('@change="onSettlementTargetYearChange"'));
  assert.ok(source.includes('function onSettlementTargetYearChange(event)'));
  assert.ok(source.includes('Tahun aktif:'));
  assert.ok(! source.includes('selectedYear'));
});

it('filter wilayah tetap bekerja bersama tahun', () => {
  const scoped = buildSettlementTargetSummary({ longRows: rows, targetYear: '2024', latestYear: '2024', scopeKapanewon: ['Kap14'] });
  assert.strictEqual(scoped.totalCount, 1);
  assert.strictEqual(scoped.status, 'NO_DATA');

  assert.ok(source.includes('settlementFilterKapanewon'));
  assert.ok(source.includes('settlementFilterKalurahan'));
});

it('empty-state NO_DATA tanpa fallback tetap ada', () => {
  assert.ok(source.includes("settlementTargetSummary.status === 'NO_DATA'"));
  assert.ok(source.includes('Nilai tahun terbaru tidak dipakai sebagai pengganti.'));
});

it('kontrak historis dan modul stasiun tetap utuh', () => {
  assert.ok(source.includes('return years.slice(-5);'));
  assert.ok(source.includes('stationFilterKapanewon'));
  assert.ok(source.includes('stationFilterKalurahan'));
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN KONTROL TAHUN: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
