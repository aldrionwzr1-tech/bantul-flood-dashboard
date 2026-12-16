/**
 * test_2g19_selected_row_contrast.mjs
 * Regresi: kontras baris wilayah terpilih pada tabel integrasi.
 */

import assert from 'node:assert';
import fs from 'node:fs';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Selected Row Contrast (2G.19)');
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

const toRgb = (hex) => {
  const clean = String(hex).replace('#', '');
  const full = clean.length === 3 ? clean.split('').map((c) => c + c).join('') : clean;
  return [0, 2, 4].map((i) => parseInt(full.slice(i, i + 2), 16) / 255);
};

const luminance = (hex) => {
  const [r, g, b] = toRgb(hex).map((v) => (v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4));
  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
};

const contrast = (a, b) => {
  const l1 = luminance(a);
  const l2 = luminance(b);
  const [hi, lo] = l1 >= l2 ? [l1, l2] : [l2, l1];
  return (hi + 0.05) / (lo + 0.05);
};

const selectedBlock = source.slice(
  source.indexOf('/* Baris terpilih:'),
  source.indexOf('/* =============================================================================', source.indexOf('/* Baris terpilih:'))
);

it('baris terpilih mempertahankan latar gelap normal', () => {
  assert.ok(selectedBlock.includes('background-color: #111D2E !important;'));
  assert.ok(! selectedBlock.includes('#DBEAFE'));
  assert.ok(! selectedBlock.includes('#BFDBFE'));
  assert.ok(! selectedBlock.includes('#1E3A5F'));
  assert.ok(! selectedBlock.includes('#24476F'));
});

it('dibedakan dengan aksen halus, bukan latar biru terang', () => {
  assert.ok(selectedBlock.includes('box-shadow: inset 3px 0 0 0'));
  assert.ok(selectedBlock.includes('inset 0 0 0 1px rgba(37, 99, 235, 0.45)'));
  assert.ok(selectedBlock.includes('color: inherit;'));
});

it('hover dan focus konsisten', () => {
  assert.ok(selectedBlock.includes('background-color: #16273D !important;'));
  assert.ok(selectedBlock.includes(':focus-visible'));
  assert.ok(selectedBlock.includes('outline: 2px solid'));
});

it('kontras teks terhadap latar selected dan hover memenuhi WCAG', () => {
  const normal = contrast('#F8FAFC', '#111D2E');
  const hover = contrast('#F8FAFC', '#16273D');

  assert.ok(normal >= 7, `Kontras normal terlalu rendah: ${normal.toFixed(2)}`);
  assert.ok(hover >= 7, `Kontras hover terlalu rendah: ${hover.toFixed(2)}`);
});

it('latar baris normal tetap gelap dan teks terang', () => {
  assert.ok(source.includes('.integrated-sector-table tbody tr {'));
  assert.ok(source.includes('background-color: #111D2E !important;'));
  assert.ok(source.includes('color: #F8FAFC;'));
});

it('logika pemilihan wilayah tidak berubah', () => {
  assert.ok(source.includes(":class=\"{ 'is-selected-row': normKey(item.kalurahan) === normKey(regionInsightData.targetKalurahan) }\""));
  assert.ok(source.includes('function onSelectIntegratedRow(item)'));
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN KONTRAS BARIS: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
