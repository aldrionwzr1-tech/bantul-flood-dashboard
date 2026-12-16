/**
 * test_2f9_consistency.mjs
 * Regresi Tahap 2F.9: konsistensi informasi setelah audit 2F.8.
 */

import assert from 'node:assert';
import fs from 'node:fs';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Dashboard Info Consistency (Tahap 2F.9)');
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

const geo = read('../resources/js/pages/GeospatialView.vue');
const risk = read('../resources/js/pages/FloodRiskView.vue');
const analytics = read('../resources/js/pages/AnalyticsView.vue');
const app = read('../resources/js/components/DashboardApp.vue');

it('Geospatial: persentase Like-for-Like tidak tampil lagi', () => {
  assert.ok(! geo.includes('{{ settlementTableSummary.pctLikeForLike }}'));
  assert.ok(! geo.includes('Number(settlementTableSummary.pctLikeForLike)'));
  assert.ok(! geo.includes('stats.changePct'));
  assert.ok(! geo.includes('Tren Perubahan'));
  assert.ok(! geo.includes('Like-for-Like'));
});

it('Geospatial: perhitungan internal Like-for-Like dipertahankan', () => {
  assert.ok(/pctLikeForLike\s*=/.test(geo));
  assert.ok(geo.includes('sumPrevLikeForLike'));
});

it('Geospatial: governance & tabel menampilkan luas dan cakupan per tahun', () => {
  assert.ok(geo.includes('Luas &amp; Cakupan Terdata per Tahun'));
  assert.ok(geo.includes('Luas {{ settlementTableSummary.latestYear }}'));
  assert.ok(geo.includes('{{ col.sum.toFixed(2) }} ha ({{ col.count }}/{{ settlementTableSummary.totalCount }})'));
});

it('Geospatial: prop settlementAnalysisStats sudah tidak dipakai', () => {
  assert.ok(! geo.includes('settlementAnalysisStats'));
  assert.strictEqual((app.match(/:settlement-analysis-stats=/g) ?? []).length, 2);
});

it('FloodRisk: nama wilayah mengikuti filter lokal', () => {
  assert.ok(risk.includes('const localRegionName = computed('));
  assert.ok(risk.includes('Tidak ada data risiko di ${localRegionName.value}'));
  assert.ok(risk.includes('catatan risiko banjir untuk {{ localRegionName }}'));
  assert.ok(! risk.includes('activeRegionName'));
});

it('FloodRisk: tidak lagi bergantung pada filter global', () => {
  assert.ok(! risk.includes('selectedKapanewon'));
  assert.ok(! risk.includes('selectedKalurahan'));
  assert.ok(! risk.includes('selectedRiskClasses'));
});

it('Analytics: narasi permukiman memakai metadata aktual', () => {
  assert.ok(analytics.includes('pendingSettlementKap'));
  assert.ok(analytics.includes('settlementTrendRange'));
  assert.ok(analytics.includes('tahun penuh ${settlementTrendRange}'));
  assert.ok(! analytics.includes('arsip 2020'));
  assert.ok(! analytics.includes('Dlingo, Piyungan, Pleret, dan Sedayu'));
});

it('hero permukiman memakai tahun yang sama dengan nilai', () => {
  const hero = geo.slice(geo.indexOf('const heroMetricsSettlement'), geo.indexOf('const heroMetricsStations'));

  assert.ok(hero.length > 0);
  assert.ok(! hero.includes('selectedYear'));
  assert.ok(hero.includes('Paparan ${target.tahun'));
  assert.ok(hero.includes('target.sumHa'));
  assert.ok(! geo.includes('selectedYear'), 'Halaman permukiman tidak boleh bergantung pada tahun global.');
});

it('kontrak historis 5 tahun dan modul stasiun tidak berubah', () => {
  assert.ok(geo.includes('return years.slice(-5);'));
  assert.ok(geo.includes('v-for="(col, idx) in settlementTableSummary.perYear"'));
  assert.ok(geo.includes('stationFilterKapanewon'));
  assert.ok(geo.includes('stationFilterKalurahan'));
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN KONSISTENSI: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
