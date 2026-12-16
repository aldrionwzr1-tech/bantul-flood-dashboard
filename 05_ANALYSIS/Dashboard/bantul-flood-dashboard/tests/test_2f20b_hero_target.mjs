/**
 * test_2f20b_hero_target.mjs
 * Regresi Tahap 2F.20B: hero permukiman memakai settlementTargetSummary.
 */

import assert from 'node:assert';
import fs from 'node:fs';
import { buildSettlementTargetSummary, settlementStatusLabel } from '../resources/js/utils/settlementTarget.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Hero Target Year (Tahap 2F.20B)');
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
  { tahun: '2024', wilayah: 'Kap13', luas_permukiman_raw: '80.57' }
];
const summary = (year) => buildSettlementTargetSummary({ longRows: rows, targetYear: year, latestYear: '2024', scopeKapanewon: KAPS });

it('istilah status mudah dipahami', () => {
  assert.strictEqual(settlementStatusLabel('FULL'), 'Lengkap');
  assert.strictEqual(settlementStatusLabel('PARTIAL'), 'Sebagian');
  assert.strictEqual(settlementStatusLabel('NO_DATA'), 'Tidak tersedia');
  assert.strictEqual(settlementStatusLabel('LAIN'), 'Tidak tersedia');
});

it('default 2024: 13/17, 956,57 ha, Sebagian', () => {
  const s = summary(null);
  assert.strictEqual(s.tahun, '2024');
  assert.strictEqual(s.validCount, 13);
  assert.strictEqual(s.totalCount, 17);
  assert.strictEqual(s.sumHa, 956.57);
  assert.strictEqual(settlementStatusLabel(s.status), 'Sebagian');
  assert.deepStrictEqual(s.pending, ['Kap14', 'Kap15', 'Kap16', 'Kap17']);
});

it('2023: 17/17, 900,00 ha, Lengkap', () => {
  const s = summary('2023');
  assert.strictEqual(s.validCount, 17);
  assert.strictEqual(s.sumHa, 900);
  assert.strictEqual(settlementStatusLabel(s.status), 'Lengkap');
});

it('2025/2019: Tidak tersedia tanpa fallback', () => {
  for (const year of ['2025', '2019']) {
    const s = summary(year);
    assert.strictEqual(s.tahun, year);
    assert.strictEqual(s.status, 'NO_DATA');
    assert.strictEqual(s.sumHa, null);
    assert.strictEqual(settlementStatusLabel(s.status), 'Tidak tersedia');
  }
});

it('hero memakai tahun summary untuk label dan nilai', () => {
  const source = fs.readFileSync(new URL('../resources/js/pages/GeospatialView.vue', import.meta.url), 'utf8');
  const hero = source.slice(source.indexOf('const heroMetricsSettlement'), source.indexOf('const heroMetricsStations'));

  assert.ok(hero.includes('settlementTargetSummary.value'));
  assert.ok(hero.includes('Paparan ${target.tahun'));
  assert.ok(hero.includes('target.sumHa'));
  assert.ok(hero.includes('target.validCount'));
  assert.ok(hero.includes('target.coverage'));
  assert.ok(hero.includes('settlementStatusLabel(target.status)'));
  assert.ok(! hero.includes('selectedYear'));
  assert.ok(! hero.includes('settlementLocalScope'));
  assert.ok(! hero.includes('latestSum'));
});

it('pending target terpisah dari pending historis', () => {
  const source = fs.readFileSync(new URL('../resources/js/pages/GeospatialView.vue', import.meta.url), 'utf8');

  assert.ok(source.includes('const settlementTargetPending = computed(() => settlementTargetSummary.value.pending);'));
  assert.ok(source.includes('const settlementPendingKapanewon = computed('));
  const pending = source.slice(source.indexOf('const settlementPendingKapanewon = computed('), source.indexOf('const settlementTableSummary = computed('));
  assert.ok(pending.includes('settlementDisplayYears.value'));
  assert.ok(pending.includes('years[years.length - 1]'));
});

it('filter lokal tetap dipakai pada hero', () => {
  const source = fs.readFileSync(new URL('../resources/js/pages/GeospatialView.vue', import.meta.url), 'utf8');
  const hero = source.slice(source.indexOf('const heroMetricsSettlement'), source.indexOf('const heroMetricsStations'));

  assert.ok(hero.includes('settlementFilterKapanewon'));
  assert.ok(hero.includes('settlementFilterKalurahan'));
});

it('kontrol UI tahun target tersedia dan hanya memakai state lokal', () => {
  const source = fs.readFileSync(new URL('../resources/js/pages/GeospatialView.vue', import.meta.url), 'utf8');

  assert.ok(source.includes(':value="settlementSelectValue"'));
  assert.ok(source.includes('@change="onSettlementTargetYearChange"'));
  assert.ok(source.includes('@click="resetSettlementTargetYear"'));
  assert.ok(source.includes('v-for="y in settlementYearOptions"'));
  assert.ok(! source.includes('v-model="settlementTargetYear"'));
  assert.ok(! source.includes('selectedYear'));
});

it('settlementLocalScope + changePct dipertahankan; kontrak historis & stasiun utuh', () => {
  const source = fs.readFileSync(new URL('../resources/js/pages/GeospatialView.vue', import.meta.url), 'utf8');

  assert.ok(source.includes('const settlementLocalScope = computed('));
  assert.ok(source.includes('changePct:'));
  assert.ok(source.includes('return years.slice(-5);'));
  assert.ok(source.includes('stationFilterKapanewon'));
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN HERO TARGET: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
