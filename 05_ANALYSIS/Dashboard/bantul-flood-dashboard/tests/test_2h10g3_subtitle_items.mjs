/**
 * test_2h10g3_subtitle_items.mjs
 * Regresi 2H.10G3: subtitle 11 item statistik/status berada tepat di bawah judul
 * (judul → subtitle → nilai), tanpa mengubah nilai atau status data.
 */

import assert from 'node:assert';
import fs from 'node:fs';
import { compileTemplate, parse } from '@vue/compiler-sfc';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Subtitle Item Statistik & Status (2H.10G3)');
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

function cardChunks(source, marker) {
  return source.split(marker).slice(1);
}

function chunkWith(chunks, text) {
  const chunk = chunks.find((c) => c.includes(text));
  assert.ok(chunk, `Blok berisi "${text}" tidak ditemukan.`);
  return chunk;
}

/** Pastikan urutan judul → subtitle → nilai di dalam satu blok. */
function assertTitleSubtitleValue(chunk, title, subtitle, value) {
  const ti = chunk.indexOf(title);
  const si = chunk.indexOf(subtitle);
  const vi = chunk.indexOf(value);

  assert.ok(ti >= 0, `Judul "${title}" tidak ditemukan.`);
  assert.ok(si > ti, `Subtitle "${subtitle}" harus setelah judul "${title}".`);
  assert.ok(vi > si, `Nilai "${value}" harus setelah subtitle pada "${title}".`);
}

const rainfall = read('../resources/js/pages/RainfallView.vue');
const rainfallTemplate = rainfall.slice(rainfall.indexOf('<template>'), rainfall.indexOf('<style'));
const kpiChunks = cardChunks(rainfallTemplate, '<article class="rainfall-kpi-card">');

it('empat statistik curah hujan: judul → subtitle → nilai', () => {
  for (const [title, value] of [
    ['Rata-rata Curah Hujan', 'kpi-card-val'],
    ['Maksimum Observasi', 'kpi-card-val highlight-red'],
    ['Minimum Observasi', 'kpi-card-val'],
    ['Cakupan Indikator', 'rainfallAnalysisStats.activeStationCount']
  ]) {
    const chunk = chunkWith(kpiChunks, title);
    assertTitleSubtitleValue(chunk, title, 'kpi-card-sub', value);
  }
});

const geo = read('../resources/js/pages/GeospatialView.vue');
const geoTemplate = geo.slice(geo.indexOf('<template>'), geo.indexOf('<style'));
const insightChunks = cardChunks(geoTemplate, '<article class="insight-card">');

it('empat statistik permukiman/status: judul → subtitle → hasil', () => {
  for (const [title, value] of [
    ['Penurunan Total 2020–2023', 'insight-metric-highlight'],
    ['Anomali Nilai 2020 vs 2021', 'insight-metric-highlight'],
    ['Integritas Geometri', 'insight-metric-highlight'],
    ['Status Data {{ settlementTargetSummary.tahun }}', 'insight-metric-highlight']
  ]) {
    const chunk = chunkWith(insightChunks, title);
    assertTitleSubtitleValue(chunk, title, 'insight-desc-sentence', value);
  }
});

const governanceChunks = cardChunks(geoTemplate, '<div class="governance-box">');

it('tiga kotak status: judul → subtitle → nilai/isi', () => {
  assertTitleSubtitleValue(
    chunkWith(governanceChunks, 'Progres Kelengkapan Wilayah'),
    'Progres Kelengkapan Wilayah',
    'like-metric-sub',
    'like-metric-highlight'
  );
  assertTitleSubtitleValue(
    chunkWith(governanceChunks, 'Kapanewon Pending Pemutakhiran'),
    'Kapanewon Pending Pemutakhiran',
    'like-metric-sub',
    'pending-chips-wrap'
  );
  assertTitleSubtitleValue(
    chunkWith(governanceChunks, 'Luas &amp; Cakupan Terdata per Tahun'),
    'Luas &amp; Cakupan Terdata per Tahun',
    'like-metric-sub',
    'like-metric-highlight'
  );
});

it('penjelasan Kapanewon pending netral dan tanpa sebab yang dikarang', () => {
  const chunk = chunkWith(governanceChunks, 'Kapanewon Pending Pemutakhiran');

  assert.ok(chunk.includes('belum tersedia atau belum berhasil direkonsiliasi'));
  assert.ok(chunk.includes('sumber resmi'));
  assert.ok(! chunk.includes('Menunggu Survei Lapangan'));
});

it('nilai dan status data tidak berubah', () => {
  assert.ok(rainfall.includes('rainfallAnalysisStats.overallMean'));
  assert.ok(rainfall.includes('rainfallAnalysisStats.maxVal'));
  assert.ok(rainfall.includes('rainfallAnalysisStats.minVal'));
  assert.ok(rainfall.includes('rainfallAnalysisStats.activeStationCount'));
  assert.ok(geo.includes('settlementFindings.changeHa'));
  assert.ok(geo.includes('settlementFindings.anomalyHa'));
  assert.ok(geo.includes('75 dari 75 Kalurahan Valid'));
  assert.ok(geo.includes('settlementTableSummary.latestCount'));
  assert.ok(geo.includes('settlementTableSummary.perYear'));
});

it('tiga subtitle curah hujan memakai teks penjelas yang ditentukan', () => {
  for (const text of [
    'Akumulasi curah hujan tahunan tertinggi dari seluruh stasiun pengamatan berdasarkan data valid yang tersedia.',
    'Akumulasi curah hujan tahunan terendah dari seluruh stasiun pengamatan berdasarkan data valid yang tersedia.',
    'Jumlah indikator yang memiliki stasiun pengamatan dengan koordinat spasial valid pada data WFS, dari total 22 indikator.'
  ]) {
    assert.ok(rainfallTemplate.includes(text), `Teks subtitle tidak ditemukan: ${text}`);
  }
});

it('subtitle KPI curah hujan tidak dikondisikan dan tidak diduplikasi', () => {
  for (const title of ['Rata-rata Curah Hujan', 'Maksimum Observasi', 'Minimum Observasi', 'Cakupan Indikator']) {
    const chunk = chunkWith(kpiChunks, title);
    const matches = chunk.match(/class="kpi-card-sub"/g) ?? [];
    assert.strictEqual(matches.length, 1, `${title}: subtitle harus tepat satu.`);

    const subTag = chunk.match(/<div[^>]*class="kpi-card-sub"[^>]*>/)?.[0] ?? '';
    assert.ok(! /v-(if|show)/.test(subTag), `${title}: subtitle tidak boleh disembunyikan v-if/v-show.`);
  }
});

it('kelas subtitle KPI memiliki gaya tampilan', () => {
  assert.ok(rainfall.includes('.kpi-card-sub {'));
});

it('render function memuat ketiga subtitle KPI (validasi DOM)', () => {
  const { descriptor } = parse(rainfall, { filename: 'RainfallView.vue' });
  const { code, errors } = compileTemplate({
    source: descriptor.template.content,
    filename: 'RainfallView.vue',
    id: 'rainfall-kpi-test'
  });

  assert.deepStrictEqual(errors, []);
  assert.strictEqual(
    (code.match(/"kpi-card-sub"/g) ?? []).length,
    4,
    'Keempat subtitle KPI harus muncul di render function.'
  );

  for (const text of [
    'Akumulasi curah hujan tahunan tertinggi dari seluruh stasiun pengamatan berdasarkan data valid yang tersedia.',
    'Akumulasi curah hujan tahunan terendah dari seluruh stasiun pengamatan berdasarkan data valid yang tersedia.',
    'Jumlah indikator yang memiliki stasiun pengamatan dengan koordinat spasial valid pada data WFS, dari total 22 indikator.'
  ]) {
    assert.ok(code.includes(text), `Teks tidak ada di render function: ${text}`);
  }
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN SUBTITLE 2H.10G3: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
