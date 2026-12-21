/**
 * test_2f7_executive_summary.mjs
 * Regresi Ringkasan Eksekutif (redesain 2G.7).
 */

import assert from 'node:assert';
import fs from 'node:fs';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Executive Summary');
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
  new URL('../resources/js/pages/ExecutiveSummaryView.vue', import.meta.url),
  'utf8'
);
const template = source.slice(source.indexOf('<template>'), source.indexOf('<style'));
const count = (text, needle) => text.split(needle).length - 1;

it('hero utama memiliki judul, deskripsi, dan dua tombol navigasi', () => {
  assert.ok(source.includes('Gambaran Risiko Banjir Kabupaten Bantul'));
  assert.ok(source.includes('$emit(\'navigate\', \'overview\')'));
  assert.ok(source.includes('$emit(\'navigate\', \'risk\')'));
  assert.ok(template.includes('Jelajahi Dashboard'));
  assert.ok(template.includes('Peta Risiko'));
});

it('statistik utama memuat 4 angka kunci', () => {
  assert.strictEqual(count(template, 'exec-stat-card'), 4);
  for (const binding of ['riskSummary.total', 'coverageSummary.totalKalurahan', 'coverageSummary.totalKapanewon', 'coverageSummary.mappedStations']) {
    assert.ok(template.includes(binding), `Binding hilang: ${binding}`);
  }
});

it('tiga fokus analisis dengan nomor dan tautan detail', () => {
  assert.strictEqual(count(template, 'exec-focus-card '), 3);
  for (const label of ['Risiko Banjir', 'Curah Hujan', 'Permukiman Rawan']) {
    assert.ok(template.includes(label));
  }
  for (const target of ['risk', 'rainfall', 'geospatial']) {
    assert.ok(template.includes(`$emit('navigate', '${target}')`));
  }
});

it('sorotan kondisi memuat peta risiko dan grafik curah hujan', () => {
  assert.ok(template.includes('id="exec-risk-map"'));
  assert.ok(template.includes('id="exec-chart-rainfall"'));
  assert.ok(source.includes('function renderRiskMiniMap()'));
  assert.ok(source.includes('function renderRainfallChart()'));
});

it('temuan utama berjumlah 4 kartu bernomor', () => {
  assert.strictEqual(count(template, 'exec-finding-card'), 4);
  for (const number of ['01', '02', '03', '04']) {
    assert.ok(template.includes(`>${number}<`), `Nomor temuan ${number} hilang.`);
  }
  assert.ok(template.includes('riskSummary.tinggi'));
  assert.ok(template.includes('annualRainfallSeries.peakYear'));
  assert.ok(template.includes('coverageSummary.latestCovered'));
  assert.ok(template.includes('coverageSummary.mappedStations'));
});

it('bagian Rekomendasi dihapus dan Temuan Utama menjadi penutup', () => {
  assert.ok(! template.includes('Rekomendasi'));
  assert.ok(! template.includes('exec-reco-card'));
  assert.strictEqual(count(template, '<UpdateNewsFeed />'), 1);

  const newsIdx = template.indexOf('<UpdateNewsFeed />');
  const findingsIdx = template.indexOf('exec-findings-grid');
  assert.ok(newsIdx >= 0 && newsIdx < findingsIdx, 'Berita harus sebelum temuan agar temuan menjadi penutup.');
});

it('bagian keterbatasan dan penutup lama sudah dihapus', () => {
  assert.ok(! template.includes('Keterbatasan Data'));
  assert.ok(! template.includes('>Penutup<'));
  assert.ok(! template.includes('Apa yang dijelaskan dashboard ini?'));
});

it('tidak ada emoji atau klaim kausal pada template', () => {
  const emoji = /[\u{1F300}-\u{1FAFF}\u{2600}-\u{27BF}]/u;
  assert.ok(! emoji.test(template), 'Emoji ditemukan pada template.');
  assert.ok(! /menyebabkan|disebabkan|akibatnya/i.test(template), 'Klaim kausal ditemukan.');
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN RINGKASAN EKSEKUTIF: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
