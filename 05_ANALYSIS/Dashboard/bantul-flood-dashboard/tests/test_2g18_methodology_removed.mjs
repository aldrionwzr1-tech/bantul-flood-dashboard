/**
 * test_2g18_methodology_removed.mjs
 * Regresi: section Metodologi & Batasan Integrasi dihapus dari Analisis Data.
 */

import assert from 'node:assert';
import fs from 'node:fs';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Methodology Section Removal (2G.18)');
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
const template = source.slice(source.indexOf('<template>'), source.indexOf('<style'));

it('section metodologi dan kelima subbagiannya tidak dirender', () => {
  for (const marker of [
    'Metodologi dan Batasan Integrasi Multi-Sektor',
    'Metodologi Integrasi Spasial',
    'Standardisasi Wilayah',
    'Integrasi Multi-Layer',
    'Agregasi Representatif',
    'Batasan Teknis Integrasi'
  ]) {
    assert.ok(! template.includes(marker), `Masih ada: ${marker}`);
  }
});

it('tidak ada wrapper metodologi yang tertinggal', () => {
  assert.ok(! template.includes('methodology-grid'));
  assert.ok(! template.includes('methodology-card'));
});

it('komponen analisis lainnya tetap tersedia', () => {
  for (const marker of [
    'Narasi Analisis Terstruktur',
    'Fokus Perhatian Wilayah Berdasarkan Data Aktual',
    'Tabel Hasil Integrasi Multi-Sektor Wilayah',
    'Wilayah Terpilih'
  ]) {
    assert.ok(template.includes(marker), `Komponen hilang: ${marker}`);
  }
});

it('filter dan binding analisis tidak berubah', () => {
  assert.ok(source.includes('analysisFilterYear'));
  assert.ok(source.includes('analysisFilterKapanewon'));
  assert.ok(source.includes('analysisFilterKalurahan'));
  assert.ok(source.includes('settlementKap'));
});

it('halaman lain tidak tersentuh', () => {
  const home = fs.readFileSync(new URL('../resources/js/pages/HomeView.vue', import.meta.url), 'utf8');
  assert.ok(home.includes('<div id="district-map"></div>'));
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN METODOLOGI: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
