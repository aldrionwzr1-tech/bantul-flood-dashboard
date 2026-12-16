/**
 * test_2f20a_settlement_target.mjs
 * Regresi Tahap 2F.20A: state/agregasi tahun target permukiman.
 */

import assert from 'node:assert';
import fs from 'node:fs';
import { buildSettlementTargetSummary, extractSettlementDataYears } from '../resources/js/utils/settlementTarget.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Settlement Target Year (Tahap 2F.20A)');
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
  ...KAPS.slice(13).map((k) => ({ tahun: '2024', wilayah: k, luas_permukiman_raw: '' })),
  ...KAPS.slice(0, 3).map((k) => ({ tahun: '2019', wilayah: k, luas_permukiman_raw: null }))
];

it('settlementDataYears hanya tahun dengan nilai valid', () => {
  assert.deepStrictEqual(extractSettlementDataYears(rows), ['2023', '2024']);
  assert.deepStrictEqual(extractSettlementDataYears([]), []);
});

it('default target = tahun terbaru (2024) → PARTIAL 13/17, 956,57 ha', () => {
  const summary = buildSettlementTargetSummary({ longRows: rows, targetYear: null, latestYear: '2024', scopeKapanewon: KAPS });

  assert.strictEqual(summary.tahun, '2024');
  assert.strictEqual(summary.status, 'PARTIAL');
  assert.strictEqual(summary.validCount, 13);
  assert.strictEqual(summary.totalCount, 17);
  assert.strictEqual(summary.sumHa, 956.57);
  assert.strictEqual(summary.coverage, 76.5);
  assert.deepStrictEqual(summary.pending, ['Kap14', 'Kap15', 'Kap16', 'Kap17']);
  assert.strictEqual(summary.hasData, true);
});

it('2023 = FULL 17/17, 900,00 ha', () => {
  const summary = buildSettlementTargetSummary({ longRows: rows, targetYear: '2023', latestYear: '2024', scopeKapanewon: KAPS });

  assert.strictEqual(summary.status, 'FULL');
  assert.strictEqual(summary.validCount, 17);
  assert.strictEqual(summary.sumHa, 900);
  assert.strictEqual(summary.coverage, 100);
  assert.deepStrictEqual(summary.pending, []);
});

it('2025 dan 2019 = NO_DATA tanpa fallback ke tahun lain', () => {
  for (const year of ['2025', '2019']) {
    const summary = buildSettlementTargetSummary({ longRows: rows, targetYear: year, latestYear: '2024', scopeKapanewon: KAPS });
    assert.strictEqual(summary.tahun, year);
    assert.strictEqual(summary.status, 'NO_DATA');
    assert.strictEqual(summary.hasData, false);
    assert.strictEqual(summary.sumHa, null);
    assert.strictEqual(summary.pending.length, 17);
  }
});

it('filter Kapanewon lokal mempersempit scope', () => {
  const full = buildSettlementTargetSummary({ longRows: rows, targetYear: '2024', latestYear: '2024', scopeKapanewon: ['Kap1'] });
  assert.strictEqual(full.status, 'FULL');
  assert.strictEqual(full.totalCount, 1);
  assert.strictEqual(full.sumHa, 73);
});

it('filter Kalurahan melalui Kapanewon induk: Kapanewon tanpa data → NO_DATA', () => {
  const summary = buildSettlementTargetSummary({ longRows: rows, targetYear: '2024', latestYear: '2024', scopeKapanewon: ['Kap14'] });

  assert.strictEqual(summary.status, 'NO_DATA');
  assert.deepStrictEqual(summary.pending, ['Kap14']);
});

it('GeospatialView menyambungkan state/computed tanpa UI dan tanpa state global', () => {
  const source = fs.readFileSync(new URL('../resources/js/pages/GeospatialView.vue', import.meta.url), 'utf8');

  assert.ok(source.includes('const settlementTargetYear = ref(null);'));
  assert.ok(source.includes('const settlementEffectiveTargetYear = computed('));
  assert.ok(source.includes('const settlementTargetSummary = computed('));
  assert.ok(source.includes('function resetSettlementTargetYear()'));
  assert.ok(source.includes('settlementTargetYear.value = null;'));
  assert.ok(source.includes(':value="settlementSelectValue"'), 'Kontrol tahun harus terhubung ke state lokal.');
  assert.ok(! source.includes('v-model="settlementTargetYear"'));
  assert.ok(! source.includes('selectedYear'), 'Tidak boleh menulis/membaca tahun global.');
});

it('kontrak lima tahun dan modul stasiun tetap utuh', () => {
  const source = fs.readFileSync(new URL('../resources/js/pages/GeospatialView.vue', import.meta.url), 'utf8');

  assert.ok(source.includes('return years.slice(-5);'));
  assert.ok(source.includes('stationFilterKapanewon'));
  assert.ok(source.includes('stationFilterKalurahan'));
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN TAHUN TARGET PERMUKIMAN: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
