/**
 * test_2f31_analytics_redesign.mjs
 * Regresi Tahap 2F.31: default agregasi kabupaten dan konsistensi Analisis Data.
 */

import assert from 'node:assert';
import fs from 'node:fs';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Analytics Redesign (Tahap 2F.31)');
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

const read = (relative) => fs.readFileSync(new URL(relative, import.meta.url), 'utf8');
const count = (source, needle) => source.split(needle).length - 1;

const analytics = read('../resources/js/pages/AnalyticsView.vue');
const home = read('../resources/js/pages/HomeView.vue');

it('default seluruh wilayah tanpa memilih satu Kalurahan otomatis', () => {
  assert.ok(! analytics.includes("targetKalurahan = 'Ngestiharjo'"));
  assert.ok(! analytics.includes("targetKapanewon = 'Kasihan'"));
  assert.ok(analytics.includes("analysisFilterKalurahan.value === 'all' && analysisFilterKapanewon.value === 'all'"));
  assert.ok(analytics.includes("regionName: 'Kabupaten Bantul'"));
  assert.ok(analytics.includes('isDefaultFallback: false'));
  assert.ok(analytics.includes('isCountyScope: true'));
});

it('agregasi kabupaten memuat risiko, hujan, dan permukiman', () => {
  assert.ok(analytics.includes('const totalZona = riskRecords.length;'));
  assert.ok(analytics.includes('const rainMean = rainValues.length > 0'));
  assert.ok(analytics.includes('const settSum = settRows.reduce('));
  assert.ok(analytics.includes('Ringkasan seluruh wilayah; pilih Kapanewon/Kalurahan untuk analisis terperinci.'));
});

it('tahun curah hujan dan permukiman memakai filter tahun yang sama', () => {
  assert.ok(analytics.includes('const rainYear = analysisFilterYear.value !== \'all\''));
  assert.ok(analytics.includes('resolveSettlementTargetYear(analysisFilterYear.value, latestSettlementYear.value)'));
  assert.ok(analytics.includes('matchedRainRows.find(r => String(r.tahun) === analysisFilterYear.value)'));
  assert.ok(! analytics.includes('matchedRainRows[matchedRainRows.length - 1]'), 'Tidak boleh fallback diam-diam ke tahun lain.');
});

it('tahun/data yang tidak tersedia dibedakan dari nol', () => {
  assert.ok(analytics.includes("'Data belum tersedia'"));
  assert.ok(analytics.includes('nilai tahun terbaru tidak dipakai sebagai pengganti') || analytics.includes('tidak tersedia pada sumber'));
});

it('seluruh bagian analisis memakai regionInsightData yang sama', () => {
  assert.ok(analytics.includes('fokusPerhatian'));
  assert.ok(analytics.includes('narasiAnalisis:'));
  for (const part of ['faktaData', 'interpretasi', 'rekomendasi', 'batasanData']) {
    const ok = analytics.includes(`regionInsightData.value.${part}`) || analytics.includes(`regionInsightData.${part}`);
    assert.ok(ok, `Narasi ${part} harus dari regionInsightData.`);
  }
  assert.ok(analytics.includes('{{ regionInsightData.regionName }}'));
  assert.ok(analytics.includes('regionInsightData.fokusPerhatian'));
});

it('tabel integrasi memakai filter lokal dan kontras baris terpilih', () => {
  assert.ok(analytics.includes('settlementKap,'));
  assert.ok(analytics.includes('background-color: #DBEAFE !important;'));
  assert.ok(analytics.includes('background-color: #1E3A5F !important;'));
  assert.ok(analytics.includes(":class=\"{ 'is-selected-row':"));
});

it('peta relasi tidak dirender di Analisis Data, peta Beranda tetap ada', () => {
  assert.ok(! analytics.includes('<div id="relation-interactive-map"'));
  assert.ok(! analytics.includes('onMounted(() => {'));
  assert.ok(home.includes('<div id="district-map"></div>'));
  assert.ok(home.includes('L.map(container'));
});

it('tidak ada panel filter ganda pada Analisis Data', () => {
  assert.strictEqual(count(analytics, 'class="card-container quality-filter-card"'), 1);
  assert.strictEqual(count(analytics, 'aria-label="Filter lokal Analisis Data"'), 0);
  assert.ok(! analytics.includes('insightSelected'), 'State paralel insightSelected harus hilang.');
  assert.strictEqual(count(analytics, 'v-model="analysisFilterYear"'), 1);
  assert.strictEqual(count(analytics, 'v-model="analysisFilterKapanewon"'), 1);
  assert.strictEqual(count(analytics, 'v-model="analysisFilterKalurahan"'), 1);
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN REDESAIN ANALISIS: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
