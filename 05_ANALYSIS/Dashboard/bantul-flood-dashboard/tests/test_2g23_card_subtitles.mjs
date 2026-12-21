/**
 * test_2g23_card_subtitles.mjs
 * Regresi: setiap kelompok kartu KPI utama memiliki subtitle dan nilai tetap.
 */

import assert from 'node:assert';
import fs from 'node:fs';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Card Subtitles (2G.23)');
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
const templateOf = (source) => source.slice(source.indexOf('<template>'), source.indexOf('<style'));

function countClass(source, token) {
  const regex = new RegExp(`class="[^"]*(?<![-\\w])${token}(?![\\w-])[^"]*"`, 'g');
  return (source.match(regex) ?? []).length;
}

const cases = [
  { file: '../resources/js/pages/HomeView.vue', card: 'kpi-card', sub: 'kpi-subtext' },
  { file: '../resources/js/pages/RainfallView.vue', card: 'rainfall-kpi-card', sub: 'kpi-card-sub' },
  { file: '../resources/js/pages/ExecutiveSummaryView.vue', card: 'exec-stat-card', sub: 'exec-stat-note' },
  { file: '../resources/js/pages/AnalyticsView.vue', card: 'insight-kpi-box', sub: 'kpi-box-sub' },
  { file: '../resources/js/pages/FloodRiskView.vue', card: 'distinction-kpi-card', sub: 'distinction-kpi-note' }
];

it('setiap kartu KPI utama memiliki subtitle', () => {
  for (const item of cases) {
    const template = templateOf(read(item.file));
    const cards = countClass(template, item.card);
    const subs = countClass(template, item.sub);

    assert.ok(cards > 0, `Kartu tidak ditemukan: ${item.file}`);
    assert.strictEqual(subs, cards, `${item.file}: ${cards} kartu vs ${subs} subtitle`);
  }
});

it('nilai indikator utama tidak berubah', () => {
  const home = read('../resources/js/pages/HomeView.vue');
  const rainfall = read('../resources/js/pages/RainfallView.vue');
  const exec = read('../resources/js/pages/ExecutiveSummaryView.vue');
  const analytics = read('../resources/js/pages/AnalyticsView.vue');
  const risk = read('../resources/js/pages/FloodRiskView.vue');

  assert.ok(home.includes('kpiData.settlementHa'));
  assert.ok(rainfall.includes('rainfallAnalysisStats.overallMean'));
  assert.ok(exec.includes('riskSummary.total'));
  assert.ok(analytics.includes('regionInsightData.triskVal'));
  assert.ok(risk.includes('riskAnalysisStats.totalRecords'));
});

it('subtitle menjelaskan konteks, bukan sekadar judul kosong', () => {
  const all = cases.map((item) => templateOf(read(item.file))).join('\n');

  assert.ok(! /kpi-subtext"[^>]*>\s*<\/span>/.test(all));
  assert.ok(! /kpi-card-sub"[^>]*>\s*<\/span>/.test(all));
  assert.ok(! /exec-stat-note"[^>]*>\s*<\/span>/.test(all));
  assert.ok(! /kpi-box-sub"[^>]*>\s*<\/span>/.test(all));
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN SUBTITLE KARTU: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
