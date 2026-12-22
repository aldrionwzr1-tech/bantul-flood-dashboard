/**
 * test_2h10j_rainfall_chart_width.mjs
 * Regresi UI: card "Tren Curah Hujan Tahunan" dibatasi lebarnya secara responsif
 * tanpa mengubah data, Chart.js, judul, legenda, atau interaksi.
 */

import assert from 'node:assert';
import fs from 'node:fs';
import { compileTemplate, parse } from '@vue/compiler-sfc';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Lebar Card Tren Curah Hujan Tahunan');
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

const css = fs.readFileSync(new URL('../../dashboard.css', import.meta.url), 'utf8');
const home = fs.readFileSync(new URL('../resources/js/pages/HomeView.vue', import.meta.url), 'utf8');
const template = home.slice(home.indexOf('<template>'), home.indexOf('<style'));

function rule(selector) {
  const escaped = selector.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  const match = css.match(new RegExp(`${escaped}\\s*\\{([^}]*)\\}`));
  return match ? match[1] : '';
}

it('baris grafik tetap grid 3 kolom di desktop', () => {
  const row = rule('.bottom-charts-row');

  assert.ok(row.includes('repeat(3, 1fr)'), 'Grid desktop harus 3 kolom.');
  assert.ok(row.includes('gap: 16px'), 'Jarak antarcard harus konsisten.');
});

it('card tren curah hujan dibatasi lebar secara responsif', () => {
  const card = rule('.bottom-charts-row > .analytics-chart-card:first-child');

  assert.ok(card.includes('width: 100%'), 'Card harus mengikuti lebar container.');
  assert.ok(card.includes('max-width: 840px'), 'Card harus memiliki batas lebar proporsional.');
  assert.ok(card.includes('margin-inline: auto'), 'Card harus tetap di tengah container.');
});

it('breakpoint tablet dan mobile dipertahankan', () => {
  const tablet = css.slice(css.indexOf('@media (max-width: 1280px)'));
  const mobile = css.slice(css.indexOf('@media (max-width: 960px)'));

  assert.ok(/\.bottom-charts-row\s*\{\s*grid-template-columns:\s*1fr 1fr/.test(tablet));
  assert.ok(/\.bottom-charts-row\s*\{\s*grid-template-columns:\s*1fr/.test(mobile));
});

it('hanya card pertama yang dibatasi; card lain tidak berubah', () => {
  assert.ok(! /\.bottom-charts-row > \.analytics-chart-card:nth-child\(2\)[^{]*\{[^}]*max-width/.test(css));
  assert.ok(! /\.bottom-charts-row > \.analytics-chart-card:nth-child\(3\)[^{]*\{[^}]*max-width/.test(css));
});

it('isi, data, dan chart card tidak berubah', () => {
  const cards = template.split('<article class="analytics-chart-card">').slice(1);

  assert.strictEqual(cards.length, 3);
  assert.ok(cards[0].includes('Tren Curah Hujan Tahunan'));
  assert.ok(cards[0].includes('id="rainfall-trend-chart"'));
  assert.ok(cards[0].includes('height: 240px'));
  assert.ok(! /<article class="analytics-chart-card"[^>]*style=/.test(template), 'Tidak boleh ada inline width.');
});

it('template tetap dapat dikompilasi', () => {
  const { descriptor } = parse(home, { filename: 'HomeView.vue' });
  const { errors } = compileTemplate({
    source: descriptor.template.content,
    filename: 'HomeView.vue',
    id: 'rainfall-chart-width-test'
  });

  assert.deepStrictEqual(errors, []);
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN LEBAR GRAFIK CURAH HUJAN: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
