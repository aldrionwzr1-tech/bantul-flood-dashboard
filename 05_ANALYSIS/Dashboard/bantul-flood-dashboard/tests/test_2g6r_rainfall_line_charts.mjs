/**
 * test_2g6r_rainfall_line_charts.mjs
 * Regresi: dua grafik curah hujan utama memakai konfigurasi garis yang sama.
 */

import assert from 'node:assert';
import fs from 'node:fs';
import { createLineLabelsPlugin } from '../resources/js/utils/chartDataLabels.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Rainfall Line Charts');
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

function chartBlock(source, startMarker, endMarker) {
  const start = source.indexOf(startMarker);
  const end = source.indexOf(endMarker, start);
  assert.ok(start >= 0 && end > start, `Blok ${startMarker} tidak ditemukan.`);

  return source.slice(start, end);
}

const home = read('../resources/js/pages/HomeView.vue');
const exec = read('../resources/js/pages/ExecutiveSummaryView.vue');

const homeBlock = chartBlock(home, 'function renderRainfallTrendChart()', "replaceChart('settlement-trend-chart'");
const execBlock = chartBlock(exec, "replaceChart('exec-chart-rainfall'", 'function renderRiskChart()');

it('Beranda: grafik curah hujan bertipe garis', () => {
  assert.ok(/replaceChart\('rainfall-trend-chart'[\s\S]{0,200}type: 'line'/.test(homeBlock));
});

it('Executive: grafik curah hujan bertipe garis', () => {
  assert.ok(execBlock.includes("type: 'line'"));
});

it('keduanya memakai plugin label garis bersama', () => {
  assert.ok(home.includes("import { createBarLabelsPlugin, createLineLabelsPlugin } from '../utils/chartDataLabels.js';"));
  assert.ok(exec.includes("import { createLineLabelsPlugin } from '../utils/chartDataLabels.js';"));
  assert.ok(homeBlock.includes('createLineLabelsPlugin('));
  assert.ok(execBlock.includes('createLineLabelsPlugin('));
  assert.ok(homeBlock.includes("id: 'homeRainfallLineLabels'"));
  assert.ok(execBlock.includes("id: 'execRainfallLineLabels'"));
});

it('garis, marker, fill, dan sumbu tahun aktif', () => {
  for (const block of [homeBlock, execBlock]) {
    assert.ok(block.includes('fill: true'));
    assert.ok(block.includes('pointRadius:'));
    assert.ok(block.includes('pointHoverRadius:'));
    assert.ok(block.includes('tension:'));
    assert.ok(block.includes('spanGaps: false'));
    assert.ok(block.includes("borderColor: '#2563EB'"));
  }
  assert.ok(homeBlock.includes('labels = years.map(y => `Tahun ${y}`)'));
});

it('tooltip dan format angka Indonesia konsisten', () => {
  assert.ok(homeBlock.includes('formatNumber(val, 1)'));
  assert.ok(homeBlock.includes('mm'));
  assert.ok(execBlock.includes('formatNumber(ctx.parsed.y, 2)'));
  assert.ok(execBlock.includes('mm/tahun'));
});

it('null tidak dianggap nol', () => {
  assert.ok(homeBlock.includes('return null;'));
  assert.ok(! /data:\s*[^,\n]*\|\|\s*0/.test(homeBlock));
  assert.ok(! /data:\s*[^,\n]*\|\|\s*0/.test(execBlock));
});

it('periode dan data masing-masing dipertahankan', () => {
  assert.ok(homeBlock.includes('allRecords.find(r =>'));
  assert.ok(homeBlock.includes('Number(r.tahun) === Number(yr)'));
  assert.ok(execBlock.includes('rows.map((r) => Number(r.val.toFixed(2)))'));
  assert.ok(execBlock.includes("r.status === 'FULL' ? r.tahun : `${r.tahun}*`"));
});

it('plugin label garis menggambar nilai valid dan melewati null', () => {
  const texts = [];
  const ctx = {
    font: '', fillStyle: '', textAlign: '', textBaseline: '',
    measureText: (text) => ({ width: String(text).length * 6 }),
    fillText: (text, x, y) => texts.push({ text, x, y }),
    save() {}, restore() {}
  };
  const chart = {
    ctx,
    chartArea: { top: 0, left: 0, right: 200, bottom: 150 },
    data: { datasets: [{ data: [10, null, 30] }] },
    getDatasetMeta: () => ({ visible: true, data: [{ x: 10, y: 100 }, { x: 20, y: 80 }, { x: 30, y: 60 }] })
  };

  const plugin = createLineLabelsPlugin({ formatter: (v) => `V${v}` });
  plugin.afterDatasetsDraw(chart);

  assert.deepStrictEqual(texts.map((t) => t.text), ['V10', 'V30']);
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN GRAFIK GARIS HUJAN: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
