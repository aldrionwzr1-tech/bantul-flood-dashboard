/**
 * test_2g9_trisk_overflow.mjs
 * Regresi Tahap 2G.9: overflow teks KPI Konteks Wilayah.
 */

import assert from 'node:assert';
import fs from 'node:fs';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: TRISK Overflow (Tahap 2G.9)');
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

it('baris KPI boleh wrap sehingga nilai tidak menyusut ekstrem', () => {
  const row = cssRule('.kpi-box-row {');
  assert.ok(row.includes('flex-wrap: wrap'));
  assert.ok(row.includes('justify-content: space-between'));
});

it('nilai memiliki lebar minimum dan tidak dipecah per karakter', () => {
  const num = cssRule('.kpi-box-row .kpi-box-num {');
  assert.ok(num.includes('min-width: 8ch'));
  assert.ok(num.includes('max-width: 100%'));
  assert.ok(num.includes('word-break: normal'));
  assert.ok(num.includes('hyphens: none'));
  assert.ok(! num.includes('break-all'));
  assert.ok(! num.includes('anywhere'));
});

it('tidak ada aturan pemenggalan per karakter pada area KPI', () => {
  const start = source.indexOf('.insight-kpi-grid.three-col');
  const end = source.indexOf('.kpi-box-sub-pill', start);
  const block = source.slice(start, end);

  assert.ok(! block.includes('word-break: break-all'));
  assert.ok(! block.includes('overflow-wrap: anywhere'));
});

it('grid memakai minmax(0, 1fr) dan tetap responsif', () => {
  assert.ok(source.includes('grid-template-columns: repeat(3, minmax(0, 1fr));'));
  assert.ok(source.includes('@media (max-width: 520px)'));
  assert.ok(source.includes('@media (max-width: 900px)'));
});

it('label dan nilai TRISK tetap tampil', () => {
  assert.ok(source.includes('<span class="kpi-box-label">Skor TRISK</span>'));
  assert.ok(source.includes('<span class="kpi-box-label">Kategori Risiko</span>'));
  assert.ok(source.includes('{{ regionInsightData.triskVal }}'));
  assert.ok(source.includes('{{ regionInsightData.kategoriRisiko }}'));
  assert.ok(source.includes('{{ regionInsightData.skorTriskVal }}'));
});

it('format ringkas: nilai TRISK tanpa prefiks, label tetap ada', () => {
  assert.ok(! source.includes('<template v-if="isNumericTrisk">TRISK </template>'));
  assert.ok(! source.includes('const isNumericTrisk = computed('));
  assert.ok(! source.includes('`TRISK ${triskVal}`'));
  assert.ok(source.includes('<span class="kpi-box-label">Skor TRISK</span>'));
  assert.ok(source.includes('const hasNumericScore = computed('));
  assert.ok(source.includes('<span v-if="hasNumericScore" class="kpi-box-class">Kelas '));

  // Format rentang dipertahankan apa adanya.
  assert.ok(source.includes('`${rawTriskNum} (rentang ${uniqueTrisk.join(\'–\')})`'));
});

it('layout KPI lama tidak dipakai lagi', () => {
  assert.ok(! source.includes('class="kpi-box-val-row"'));
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN OVERFLOW TRISK: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
