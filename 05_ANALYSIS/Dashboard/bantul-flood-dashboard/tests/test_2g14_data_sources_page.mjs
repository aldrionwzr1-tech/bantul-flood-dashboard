/**
 * test_2g14_data_sources_page.mjs
 * Regresi 2G.14: penyederhanaan halaman Sumber Data & label cakupan.
 */

import assert from 'node:assert';
import fs from 'node:fs';
import { normalizeDataSourceMetadata } from '../resources/js/utils/dataSourceMetadata.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Data Sources Page (2G.14)');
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
  new URL('../resources/js/pages/DataSourcesView.vue', import.meta.url),
  'utf8'
);

it('label cakupan membedakan lengkap, parsial, tidak tersedia, belum dapat dinilai', () => {
  const labels = (coverage) => normalizeDataSourceMetadata([{ source_name: 'X', status: 'SUCCESS', coverage_status: coverage }])[0].coverageLabel;

  assert.strictEqual(labels('SUCCESS'), 'Cakupan Penuh');
  assert.strictEqual(labels('PARTIAL'), 'Cakupan Parsial');
  assert.strictEqual(labels('NO_DATA'), 'Tidak tersedia');
  assert.strictEqual(labels('NOT_EVALUATED'), 'Belum dapat dinilai');
});

it('status sinkronisasi tidak menyamakan diri dengan cakupan', () => {
  const [row] = normalizeDataSourceMetadata([{
    source_name: 'Satu Data Bantul - Curah Hujan',
    status: 'SUCCESS',
    coverage_status: 'PARTIAL'
  }]);

  assert.strictEqual(row.syncLabel, 'Sukses');
  assert.strictEqual(row.coverageLabel, 'Cakupan Parsial');
  assert.notStrictEqual(row.syncLabel, row.coverageLabel);
});

it('tiga bagian yang diminta tidak lagi dirender pada halaman Sumber Data', () => {
  for (const title of [
    'TENTANG INISIATIF',
    'Pertanyaan yang Dijawab oleh Dashboard',
    'Alur Pengolahan Data Spasial Bantul Flood Intelligence'
  ]) {
    const idx = source.indexOf(title);
    assert.ok(idx >= 0, `Judul tidak ditemukan: ${title}`);
    const before = source.slice(Math.max(0, idx - 500), idx);
    assert.ok(
      before.includes("activeView === 'about'"),
      `${title} harus dibatasi ke halaman Tentang (about).`
    );
  }
});

it('bagian Sumber Data yang wajib dipertahankan tetap ada', () => {
  assert.ok(source.includes('Status &amp; Kesegaran Sumber Data'));
  assert.ok(source.includes('Inventarisasi Sumber API'));
  assert.ok(source.includes('Metadata, Periode, Satuan, dan Kelengkapan Data'));
  assert.ok(source.includes('dataSourceRows'));
});

it('grid dua kolom hanya tampil pada halaman Tentang', () => {
  assert.ok(source.includes('<div v-if="activeView === \'about\'" class="two-col-grid">'));
});

it('glosarium dan batasan sistem tidak lagi dirender pada halaman Sumber Data', () => {
  assert.ok(! source.includes('Glosarium Istilah Teknis'));

  const gridIdx = source.indexOf('<div v-if="activeView === \'about\'" class="two-col-grid">');
  const batasanIdx = source.indexOf('Batasan Sistem &amp; Keterbatasan Metodologis');
  assert.ok(gridIdx >= 0);
  assert.ok(batasanIdx > gridIdx, 'Batasan harus berada di dalam grid yang hanya tampil pada halaman Tentang.');
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN HALAMAN SUMBER: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
