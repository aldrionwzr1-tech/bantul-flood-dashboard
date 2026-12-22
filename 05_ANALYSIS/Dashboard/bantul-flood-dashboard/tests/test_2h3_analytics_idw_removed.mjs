/**
 * test_2h3_analytics_idw_removed.mjs
 * Regresi: IDW dihapus dari Analisis Data; observasi resmi & filter tetap.
 */

import assert from 'node:assert';
import fs from 'node:fs';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Analytics IDW Removal (2H.3)');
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

const analytics = fs.readFileSync(
  new URL('../resources/js/pages/AnalyticsView.vue', import.meta.url),
  'utf8'
);

it('tidak ada referensi IDW tersisa di Analytics', () => {
  assert.deepStrictEqual(analytics.match(/\bidw|IDW/gi) ?? [], []);
  assert.ok(! analytics.includes('areaRainfallEstimates'));
  assert.ok(! analytics.includes('findAreaEstimate'));
});

it('indikator curah hujan resmi tetap dipertahankan', () => {
  assert.ok(analytics.includes('observedRainfallIndex'));
  assert.ok(analytics.includes('observedRainfallFor'));
  assert.ok(analytics.includes('rainfallRecords'));
  assert.ok(analytics.includes('Curah Hujan Tahunan (Observasi Stasiun)'));
});

it('analisis risiko dan permukiman tetap tersedia', () => {
  assert.ok(analytics.includes('riskRecords'));
  assert.ok(analytics.includes('settlementKap'));
  assert.ok(analytics.includes('settlementKal'));
  assert.ok(analytics.includes('riskIndicators'));
});

it('filter tahun, kapanewon, dan kalurahan tetap berfungsi', () => {
  assert.ok(analytics.includes('analysisFilterYear'));
  assert.ok(analytics.includes('analysisFilterKapanewon'));
  assert.ok(analytics.includes('analysisFilterKalurahan'));
  assert.ok(analytics.includes('resolveSettlementTargetYear(analysisFilterYear.value, latestSettlementYear.value)'));
});

it('data tidak tersedia dibedakan dari nol', () => {
  assert.ok(analytics.includes("'Data tidak tersedia'"));
  assert.ok(analytics.includes("if (raw === null || raw === undefined || raw === '') return;"));
  assert.ok(! /curah_hujan_mm[^\n]*\|\|\s*0/.test(analytics));
});

it('tabel integrasi menampilkan observasi atau belum tersedia', () => {
  assert.ok(analytics.includes('Observasi Stasiun'));
  assert.ok(analytics.includes('Data belum tersedia'));
  assert.ok(analytics.includes('observedRainfallFor(kapName, rainYearForTable)'));
});

it('jalur import histori IDW sudah dihapus dari command', () => {
  const cmdPath = new URL('../app/Console/Commands/ImportIdwHistoryCommand.php', import.meta.url);
  assert.ok(! fs.existsSync(cmdPath), 'Command import histori IDW tidak boleh terdaftar kembali.');

  const geospatial = fs.readFileSync(
    new URL('../app/Console/Commands/ImportGeospatialCommand.php', import.meta.url),
    'utf8'
  );
  assert.ok(! /interpolasi/i.test(geospatial), 'Opsi dataset interpolasi IDW harus dihapus.');
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN IDW ANALYTICS: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
