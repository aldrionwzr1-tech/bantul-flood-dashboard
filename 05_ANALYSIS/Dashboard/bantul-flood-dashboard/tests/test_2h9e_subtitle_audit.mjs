/**
 * test_2h9e_subtitle_audit.mjs
 * Audit subtitle lintas halaman: setiap chip hero, insight card, dan KPI utama
 * memiliki penjelas; tidak ada subtitle yang menjelaskan estimasi IDW.
 */

import assert from 'node:assert';
import fs from 'node:fs';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Subtitle Audit (2H.9E)');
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

const PAGES = [
  'HomeView.vue',
  'RainfallView.vue',
  'AnalyticsView.vue',
  'ExecutiveSummaryView.vue',
  'FloodRiskView.vue',
  'GeospatialView.vue',
  'DataSourcesView.vue'
];

const read = (file) => fs.readFileSync(new URL(`../resources/js/pages/${file}`, import.meta.url), 'utf8');
const countClass = (text, token) =>
  (text.match(new RegExp(`class="[^"]*(?<![-\\w])${token}(?![\\w-])[^"]*"`, 'g')) ?? []).length;

it('setiap chip hero memiliki note penjelas', () => {
  const missing = [];
  let total = 0;

  for (const file of PAGES) {
    const source = read(file);
    for (const block of source.matchAll(/const\s+(heroMetrics\w+)\s*=\s*computed\(/g)) {
      const start = block.index;
      const end = source.indexOf('];', start);
      const chunk = source.slice(start, end > 0 ? end : start + 3000);
      for (const obj of chunk.split(/\{\s*label:/).slice(1)) {
        total++;
        const head = obj.split(/\}\s*[,;]?\s*(?:\{|$)/)[0];
        if (! /note\s*:/.test(head)) missing.push(`${file}:${block[1]}`);
      }
    }
  }

  assert.ok(total >= 20, `Chip hero ditemukan: ${total}`);
  assert.deepStrictEqual(missing, [], `Chip tanpa note: ${missing.join(', ')}`);
});

it('setiap insight card memiliki penjelasan', () => {
  const missing = [];
  let total = 0;

  for (const file of PAGES) {
    const source = read(file);
    const regex = /<article[^>]*class="[^"]*insight-card[^"]*"[^>]*>/g;
    let match;
    while ((match = regex.exec(source)) !== null) {
      total++;
      const end = source.indexOf('</article>', match.index);
      const block = source.slice(match.index, end > 0 ? end : match.index + 2000);
      if (! /insight-desc|<p\b|makna|alasan|note/.test(block)) missing.push(file);
    }
  }

  assert.ok(total >= 8, `Insight card ditemukan: ${total}`);
  assert.deepStrictEqual(missing, [], `Insight tanpa penjelasan: ${missing.join(', ')}`);
});

it('kelompok KPI utama memiliki subtitle', () => {
  const cases = [
    ['HomeView.vue', 'kpi-card', 'kpi-subtext'],
    ['RainfallView.vue', 'rainfall-kpi-card', 'kpi-card-sub'],
    ['ExecutiveSummaryView.vue', 'exec-stat-card', 'exec-stat-note'],
    ['AnalyticsView.vue', 'insight-kpi-box', 'kpi-box-sub'],
    ['FloodRiskView.vue', 'distinction-kpi-card', 'distinction-kpi-note']
  ];

  for (const [file, card, sub] of cases) {
    const template = read(file).slice(read(file).indexOf('<template>'));
    const cards = countClass(template, card);
    const subs = countClass(template, sub);
    assert.ok(cards > 0, `Kartu ${card} tidak ditemukan di ${file}`);
    assert.strictEqual(subs, cards, `${file}: ${cards} kartu vs ${subs} subtitle`);
  }
});

it('tidak ada subtitle yang menjelaskan estimasi IDW', () => {
  for (const file of PAGES) {
    const matches = read(file).match(/\bIDW\b/gi) ?? [];
    assert.deepStrictEqual(matches, [], `${file} masih menyebut IDW`);
  }
});

it('seluruh halaman sasaran tersedia dan dapat dibaca', () => {
  for (const file of PAGES) {
    assert.ok(read(file).length > 1000, `${file} tidak valid`);
  }
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL AUDIT SUBTITLE: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
