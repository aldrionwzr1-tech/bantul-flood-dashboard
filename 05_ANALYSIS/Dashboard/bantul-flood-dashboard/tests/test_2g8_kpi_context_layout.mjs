/**
 * test_2g8_kpi_context_layout.mjs
 * Regresi: layout Konteks Wilayah (KPI TRISK, hujan, permukiman) di Analisis Data.
 */

import assert from 'node:assert';
import fs from 'node:fs';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: KPI Context Layout (2G.8)');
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

it('TRISK dipisah menjadi baris label–nilai dan kategori', () => {
  assert.ok(source.includes('<span class="kpi-box-label">Skor TRISK</span>'));
  assert.ok(source.includes('<span class="kpi-box-label">Kategori Risiko</span>'));
  assert.ok(source.includes('{{ regionInsightData.triskVal }}'));
  assert.ok(source.includes('{{ regionInsightData.kategoriRisiko }}'));
});

it('tidak ada lagi kpi-box-val-row pada template', () => {
  assert.ok(! source.includes('class="kpi-box-val-row"'));
});

it('grid memakai minmax(0, 1fr) agar kolom dapat menyusut', () => {
  assert.ok(source.includes('grid-template-columns: repeat(3, minmax(0, 1fr));'));
});

it('label kiri dan nilai kanan dengan wrapping normal', () => {
  assert.ok(source.includes('justify-content: space-between;'));
  assert.ok(source.includes('.kpi-box-row .kpi-box-num'));
  assert.ok(source.includes('min-width: 0;'));
  assert.ok(source.includes('text-align: right;'));
  assert.ok(source.includes('overflow-wrap: break-word;'));
  assert.ok(source.includes('word-break: normal;'));
});

it('layar kecil mengizinkan wrap tanpa memotong teks', () => {
  assert.ok(source.includes('@media (max-width: 520px)'));
  assert.ok(source.includes('.kpi-box-row {'));
  assert.ok(source.includes('flex-wrap: wrap;'));
});

it('seluruh indikator dan subteks tetap ditampilkan', () => {
  for (const binding of ['triskVal', 'kategoriRisiko', 'rainfallDisplay', 'settlementDisplay', 'skorTriskVal', 'recordCount']) {
    assert.ok(source.includes(`regionInsightData.${binding}`), `Binding hilang: ${binding}`);
  }
  assert.ok(source.includes('rainfallSubText'));
  assert.ok(source.includes('settlementSubText'));
});

it('Ringkasan Eksekutif tidak lagi memuat bagian Rekomendasi', () => {
  const exec = fs.readFileSync(new URL('../resources/js/pages/ExecutiveSummaryView.vue', import.meta.url), 'utf8');
  const execTemplate = exec.slice(exec.indexOf('<template>'), exec.indexOf('<style'));
  assert.ok(! execTemplate.includes('Rekomendasi'));
  assert.ok(! execTemplate.includes('exec-reco-card'));
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN LAYOUT KONTEKS: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
