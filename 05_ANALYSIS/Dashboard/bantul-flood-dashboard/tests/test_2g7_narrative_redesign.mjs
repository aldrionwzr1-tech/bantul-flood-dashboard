/**
 * test_2g7_narrative_redesign.mjs
 * Regresi Tahap 2G.7: redesain Narasi Analisis Terstruktur.
 */

import assert from 'node:assert';
import fs from 'node:fs';
import { splitNarrativeItems } from '../resources/js/utils/narrativeSections.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Narrative Redesign (Tahap 2G.7)');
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

it('split lines: nomor awal dipindah ke badge tanpa menghilangkan teks', () => {
  assert.deepStrictEqual(
    splitNarrativeItems('1. Satu.\n2. Dua.', { mode: 'lines' }),
    ['Satu.', 'Dua.']
  );
});

it('split sentences: kalimat utuh dipertahankan', () => {
  assert.deepStrictEqual(
    splitNarrativeItems('Fakta satu. Fakta dua.'),
    ['Fakta satu.', 'Fakta dua.']
  );
});

it('auto memilih lines bila ada newline; kosong aman', () => {
  assert.deepStrictEqual(splitNarrativeItems('01. A\n02. B'), ['A', 'B']);
  assert.deepStrictEqual(splitNarrativeItems(''), []);
  assert.deepStrictEqual(splitNarrativeItems(null), []);
});

it('tidak ada kata yang hilang setelah pemecahan', () => {
  const text = 'Curah hujan 2.427,26 mm. Permukiman 956,57 ha.';
  const joined = splitNarrativeItems(text).join(' ');
  assert.strictEqual(joined.replace(/\s+/g, ' '), text);
});

it('empat bagian utama tetap ada dengan warna berbeda', () => {
  for (const title of ['Fakta Data Wilayah', 'Interpretasi Penilaian Baku', 'Rekomendasi Tindakan', 'Batasan Data']) {
    assert.ok(source.includes(title), `Bagian hilang: ${title}`);
  }
  for (const cls of ['narrative-card--facts', 'narrative-card--interp', 'narrative-card--rec', 'narrative-card--limits']) {
    assert.ok(source.includes(cls), `Kelas warna hilang: ${cls}`);
  }
});

it('seluruh isi narasi lama tetap dirender', () => {
  for (const field of ['faktaData', 'interpretasi', 'batasanData']) {
    assert.ok(source.includes(`regionInsightData.value.${field}`), `Field hilang: ${field}`);
  }
  assert.ok(source.includes('regionInsightData.rekomendasi'), 'Field hilang: rekomendasi');
  for (const computedName of ['narrativeFacts', 'narrativeInterpretation', 'narrativeLimitations', 'narrativeTechnicalRecommendations']) {
    assert.ok(source.includes(computedName), `Computed hilang: ${computedName}`);
  }
});

it('penomoran biasa 01, 02, ... konsisten', () => {
  assert.ok(source.includes("String(idx + 1).padStart(2, '0')"));
  assert.ok(source.includes('narrative-card-index">01<'));
  assert.ok(source.includes('narrative-card-index">04<'));
});

it('tidak ada emoji atau ikon dekoratif pada blok narasi', () => {
  const start = source.indexOf('narrative-sections-grid');
  const end = source.indexOf('Fokus Perhatian Wilayah', start);
  const block = source.slice(start, end);

  assert.ok(! /[\u{1F300}-\u{1FAFF}\u{2600}-\u{27BF}]/u.test(block), 'Emoji ditemukan.');
  for (const icon of ['<Database', '<SlidersHorizontal', '<CheckCircle2', '<AlertTriangle', '<FileText']) {
    assert.ok(! block.includes(icon), `Ikon dekoratif ditemukan: ${icon}`);
  }
});

it('layout responsif empat-dua-satu kolom dan teks panjang aman', () => {
  assert.ok(source.includes('grid-template-columns: repeat(4, minmax(0, 1fr));'));
  assert.ok(source.includes('grid-template-columns: repeat(2, minmax(0, 1fr));'));
  assert.ok(source.includes('@media (max-width: 800px)'));
  assert.ok(source.includes('overflow-wrap: anywhere;'));
  assert.ok(source.includes('line-height: 1.65;'));
});
