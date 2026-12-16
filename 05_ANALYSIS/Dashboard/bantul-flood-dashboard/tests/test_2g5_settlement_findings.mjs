/**
 * test_2g5_settlement_findings.mjs
 * Regresi Tahap 2G.5: Temuan Utama Permukiman mengikuti filter wilayah.
 */

import assert from 'node:assert';
import fs from 'node:fs';
import { buildSettlementFindings } from '../resources/js/utils/settlementFindings.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Settlement Findings (Tahap 2G.5)');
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

const YEARS = ['2020', '2021', '2022', '2023', '2024'];
const rows = [
  { tahun: '2020', wilayah: 'A', luas_permukiman_raw: '100' },
  { tahun: '2021', wilayah: 'A', luas_permukiman_raw: '110' },
  { tahun: '2022', wilayah: 'A', luas_permukiman_raw: '90' },
  { tahun: '2023', wilayah: 'A', luas_permukiman_raw: '80' },
  { tahun: '2024', wilayah: 'A', luas_permukiman_raw: '70' },
  { tahun: '2020', wilayah: 'B', luas_permukiman_raw: '50' },
  { tahun: '2021', wilayah: 'B', luas_permukiman_raw: '50' },
  { tahun: '2022', wilayah: 'B', luas_permukiman_raw: '40' },
  { tahun: '2023', wilayah: 'B', luas_permukiman_raw: '30' }
];

it('agregasi kabupaten memakai seluruh baris', () => {
  const f = buildSettlementFindings({ longRows: rows, scopeName: '', years: YEARS });
  assert.strictEqual(f.scopeName, 'Kabupaten Bantul');
  assert.strictEqual(f.firstVal, 150);
  assert.strictEqual(f.lastFullVal, 110);
  assert.strictEqual(f.changeHa, -40);
  assert.strictEqual(f.changePct, -26.67);
  assert.strictEqual(f.anomalyHa, 10);
});

it('pergantian Kapanewon memakai cakupan wilayah tersebut', () => {
  const a = buildSettlementFindings({ longRows: rows, scopeName: 'A', years: YEARS });
  assert.strictEqual(a.scopeName, 'A');
  assert.strictEqual(a.firstVal, 100);
  assert.strictEqual(a.changeHa, -20);
  assert.strictEqual(a.changePct, -20);

  const b = buildSettlementFindings({ longRows: rows, scopeName: 'B', years: YEARS });
  assert.strictEqual(b.firstVal, 50);
  assert.strictEqual(b.changeHa, -20);
  assert.strictEqual(b.changePct, -40);
  assert.strictEqual(b.anomalyHa, 0);
});

it('pergantian Kalurahan memakai baris Kalurahan', () => {
  const kalRows = [{ tahun: '2020', wilayah: 'Kal1', luas_permukiman_raw: '12.5' }, { tahun: '2023', wilayah: 'Kal1', luas_permukiman_raw: '10' }];
  const f = buildSettlementFindings({ longRows: kalRows, scopeName: 'Kal1', years: YEARS });
  assert.strictEqual(f.firstVal, 12.5);
  assert.strictEqual(f.changeHa, -2.5);
});

it('rentang tahun mengikuti daftar tahun yang diberikan', () => {
  const shifted = buildSettlementFindings({ longRows: rows, scopeName: '', years: ['2021', '2022', '2023', '2024'] });
  assert.strictEqual(shifted.firstYear, '2021');
  assert.strictEqual(shifted.lastFullYear, '2023');
});

it('data kosong tidak menghasilkan angka menyesatkan', () => {
  const f = buildSettlementFindings({ longRows: [], scopeName: '', years: YEARS });
  assert.strictEqual(f.firstVal, null);
  assert.strictEqual(f.changeHa, null);
  assert.strictEqual(f.changePct, null);
  assert.strictEqual(f.anomalyHa, null);
});

it('cakupan parsial: tahun awal hilang → perbandingan tidak diklaim', () => {
  const partial = [{ tahun: '2021', wilayah: 'A', luas_permukiman_raw: '110' }, { tahun: '2022', wilayah: 'A', luas_permukiman_raw: '90' }];
  const f = buildSettlementFindings({ longRows: partial, scopeName: 'A', years: YEARS });
  assert.strictEqual(f.firstVal, null);
  assert.strictEqual(f.changeHa, null);
  assert.strictEqual(f.anomalyHa, null);
});

it('template: kartu mengikuti scope dan tahun target', () => {
  const source = fs.readFileSync(new URL('../resources/js/pages/GeospatialView.vue', import.meta.url), 'utf8');

  assert.ok(source.includes('settlementFindings'));
  assert.ok(source.includes('settlementTargetSummary'));
  assert.ok(source.includes('settlementTargetPending'));
  assert.ok(! source.includes('Turun 94,11 ha'));
  assert.ok(! source.includes('Perubahan 0,00% (+0,02 ha)'));

  // Kartu integritas geometri tetap bersifat global.
  assert.ok(source.includes('75 dari 75 Kalurahan Valid'));
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN TEMUAN PERMUKIMAN: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
