/**
 * test_2g9r_indicator_layout.mjs
 * Regresi: layout indikator Konteks Wilayah (TRISK) horizontal.
 */

import assert from 'node:assert';
import fs from 'node:fs';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Indicator Context Layout');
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

const source = fs.readFileSync(
  new URL('../resources/js/pages/AnalyticsView.vue', import.meta.url),
  'utf8'
);

function cssRule(selector) {
  const start = source.indexOf(selector);
  assert.ok(start >= 0, `Selector tidak ditemukan: ${selector}`);
  const open = source.indexOf('{', start);
  const close = source.indexOf('}', open);
  return source.slice(open + 1, close);
}

it('sumber teks TRISK adalah indikator fokus wilayah', () => {
  assert.ok(source.includes("namaIndikator: 'TRISK (Total Risiko Banjir)'"));
  const start = source.indexOf('const narrativeIndicators = computed(');
  const block = source.slice(start, start + 900);
  assert.ok(block.includes('regionInsightData.value.fokusPerhatian'));
  assert.ok(block.includes('namaIndikator'));
});

it('baris indikator memakai layout vertikal label–nilai, bukan grid sempit', () => {
  const row = cssRule('.narrative-indicator-row {');
  assert.ok(row.includes('display: flex'));
  assert.ok(row.includes('flex-direction: column'));
  assert.ok(row.includes('overflow-wrap: break-word'));
  assert.ok(row.includes('word-break: normal'));
  assert.ok(! row.includes('grid-template-columns'));
  assert.ok(! row.includes('anywhere'));
});

it('pasangan label–nilai horizontal dan dapat membungkus', () => {
  const pair = cssRule('.narrative-indicator-pair {');
  assert.ok(pair.includes('display: flex'));
  assert.ok(pair.includes('flex-wrap: wrap'));
  assert.ok(pair.includes('justify-content: space-between'));

  const label = cssRule('.narrative-indicator-label {');
  assert.ok(label.includes('flex: 1 1 90px'));
});

it('nilai tidak dipecah per karakter', () => {
  const value = cssRule('.narrative-indicator-value,');
  assert.ok(value.includes('min-width: 6ch'));
  assert.ok(value.includes('text-align: right'));
  assert.ok(value.includes('word-break: keep-all'));
  assert.ok(! value.includes('break-all'));
  assert.ok(! value.includes('anywhere'));
});

it('template menampilkan label Skor TRISK dan Kategori Risiko', () => {
  assert.ok(source.includes('{{ ind.valueLabel }}'));
  assert.ok(source.includes('{{ ind.scoreLabel }}'));
  assert.ok(source.includes('{{ ind.value }}'));
  assert.ok(source.includes('{{ ind.score }}'));
  assert.ok(source.includes('{{ ind.name }}'));

  assert.ok(source.includes("valueLabel: 'Skor TRISK'"));
  assert.ok(source.includes("scoreLabel: 'Kategori Risiko'"));
});

it('tidak ada aturan pemenggalan per karakter pada area indikator', () => {
  const start = source.indexOf('.narrative-indicator-list');
  const end = source.indexOf('.narrative-numbered-box', start);
  const block = source.slice(start, end);
  assert.ok(! block.includes('word-break: break-all'));
  assert.ok(! block.includes('overflow-wrap: anywhere'));
});

it('KPI curah hujan dan permukiman tetap ditampilkan', () => {
  assert.ok(source.includes('regionInsightData.rainfallDisplay'));
  assert.ok(source.includes('regionInsightData.settlementDisplay'));
  assert.ok(source.includes('Curah Hujan Wilayah'));
  assert.ok(source.includes('Permukiman Rawan Banjir'));
});

it('Fakta Data Wilayah tidak diubah', () => {
  assert.ok(source.includes('narrativeFacts'));
  assert.ok(source.includes('regionInsightData.value.faktaData'));
  assert.ok(source.includes('narrative-subcard'));
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN LAYOUT INDIKATOR: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
