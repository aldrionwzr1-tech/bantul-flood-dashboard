/**
 * test_2h4_executive_idw_removed.mjs
 * Regresi: IDW dihapus dari Ringkasan Eksekutif, ringkasan resmi dipertahankan.
 */

import assert from 'node:assert';
import fs from 'node:fs';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Executive IDW Removal (2H.4)');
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

const exec = fs.readFileSync(
  new URL('../resources/js/pages/ExecutiveSummaryView.vue', import.meta.url),
  'utf8'
);

it('tidak ada referensi IDW tersisa di Ringkasan Eksekutif', () => {
  assert.deepStrictEqual(exec.match(/\bidw|IDW/gi) ?? [], []);
  assert.ok(! exec.includes('getIdwYear'));
  assert.ok(! exec.includes('getIdwStationCount'));
});

it('ringkasan risiko, permukiman, dan hujan resmi dipertahankan', () => {
  assert.ok(exec.includes('riskSummary'));
  assert.ok(exec.includes('coverageSummary'));
  assert.ok(exec.includes('annualRainfallSeries'));
  assert.ok(exec.includes('settlementPeriodRange'));
  assert.ok(exec.includes('rainfallPeriodRange'));
  assert.ok(exec.includes('id="exec-chart-rainfall"'));
  assert.ok(exec.includes('<SourceMeta'));
});

it('temuan spasial tidak lagi mengklaim IDW', () => {
  assert.ok(exec.includes('Keterpaduan Spasial Stasiun'));
  assert.ok(exec.includes('coverageSummary.mappedStations'));
  assert.ok(exec.includes('indicatorCount'));
  assert.ok(! exec.includes('analisis IDW Power-2'));
});

it('grafik hujan dilabeli sebagai observasi stasiun', () => {
  assert.ok(exec.includes('Rata-rata observasi stasiun curah hujan'));
});

it('nilai kosong tetap tidak tersedia', () => {
  assert.ok(exec.includes("if (raw === null || raw === undefined || raw === '') return null;"));
  assert.ok(exec.includes("'Data belum tersedia'"));
  assert.ok(! /rata_rata_mm[^\n]*\|\|\s*0/.test(exec));
});

it('mesin dan jalur import IDW tetap tidak ada di kode produksi', () => {
  assert.ok(
    ! fs.existsSync(new URL('../app/Services/RainfallInterpolationService.php', import.meta.url)),
    'RainfallInterpolationService tidak boleh kembali.'
  );
  assert.ok(
    ! fs.existsSync(new URL('../app/Console/Commands/ImportIdwHistoryCommand.php', import.meta.url)),
    'ImportIdwHistoryCommand tidak boleh kembali.'
  );
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN IDW EKSEKUTIF: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
