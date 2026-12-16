/**
 * test_2f22a_settlement_scope_labels.mjs
 * Regresi Tahap 2F.22A: scope kosong & label tahun dua daftar pending.
 */

import assert from 'node:assert';
import fs from 'node:fs';
import { buildSettlementTargetSummary, settlementPendingNote } from '../resources/js/utils/settlementTarget.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Settlement Scope & Pending Labels (2F.22A)');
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

const source = fs.readFileSync(new URL('../resources/js/pages/GeospatialView.vue', import.meta.url), 'utf8');
const hero = source.slice(source.indexOf('const heroMetricsSettlement'), source.indexOf('const heroMetricsStations'));

it('scope kosong → pesan eksplisit, bukan "Seluruh Kapanewon"', () => {
  const note = settlementPendingNote('2024', 0, []);
  assert.strictEqual(note, 'Tidak ada Kapanewon dalam cakupan');
  assert.ok(! note.includes('Seluruh'));
});

it('scope lengkap → menyebut tahun target', () => {
  assert.strictEqual(
    settlementPendingNote('2023', 17, []),
    'Seluruh 17 Kapanewon pada 2023 terdata'
  );
});

it('scope parsial → label tahun dan nama wilayah', () => {
  assert.strictEqual(
    settlementPendingNote('2024', 17, ['A', 'B', 'C', 'D']),
    '2024: 4 Kapanewon belum tersedia: A, B, C, D'
  );
  assert.strictEqual(
    settlementPendingNote('2024', 17, ['A', 'B', 'C', 'D', 'E']),
    '2024: 5 Kapanewon belum tersedia'
  );
});

it('summarize scope kosong → totalCount 0, pending kosong, NO_DATA', () => {
  const summary = buildSettlementTargetSummary({
    longRows: [{ tahun: '2024', wilayah: 'Bantul', luas_permukiman_raw: '10' }],
    targetYear: '2024',
    latestYear: '2024',
    scopeKapanewon: []
  });

  assert.strictEqual(summary.totalCount, 0);
  assert.deepStrictEqual(summary.pending, []);
  assert.strictEqual(summary.status, 'NO_DATA');
});

it('hero memakai pending target dan label tahun target', () => {
  assert.ok(hero.includes('settlementPendingNote(target.tahun, target.totalCount, settlementTargetPending.value)'));
  assert.ok(hero.includes('settlementTargetPending'));
  assert.ok(hero.includes('Status Data ${target.tahun'));
  assert.ok(! hero.includes('settlementPendingKapanewon'));
});

it('tabel historis tetap memakai pending historis dengan label tahunnya', () => {
  assert.ok(source.includes('Pending {{ settlementTableSummary.latestYear }}: {{ settlementPendingKapanewon.length }}'));
  const tableNote = source.slice(source.indexOf('Pending {{ settlementTableSummary.latestYear }}'), source.indexOf('Pending {{ settlementTableSummary.latestYear }}') + 600);
  assert.ok(tableNote.includes('settlementPendingKapanewon'));
  assert.ok(! tableNote.includes('settlementTargetPending'));
});

it('tidak ada state tahun global dan modul stasiun tetap terpisah', () => {
  assert.ok(! source.includes('selectedYear'));
  assert.ok(source.includes('stationFilterKapanewon'));
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN SCOPE & LABEL PENDING: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
