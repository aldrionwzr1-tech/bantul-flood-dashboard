import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { extractAllAvailableYears } from '../resources/js/utils/periodMetadata.js';

const projectRoot = process.cwd();

// 1. Ambil payload aktual dari DashboardController::data() melalui PHP CLI
const phpCode = `
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
$ctrl = app(App\\Http\\Controllers\\DashboardController::class);
$resp = $ctrl->data();
echo $resp->getContent();
`;
const rawJson = execFileSync('php', ['-r', phpCode.replace(/\r?\n/g, ' ')], {
  cwd: projectRoot,
  encoding: 'utf8',
  maxBuffer: 50 * 1024 * 1024
});
const payload = JSON.parse(rawJson);

const allRecords = payload.sources?.rainfallRecords ?? [];
const estimatesPhp = `
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
$rows = Illuminate\\Support\\Facades\\DB::table('fact_curah_hujan_interpolasi')->orderBy('tahun')->orderBy('tingkat_wilayah')->orderBy('wilayah')->get();
echo json_encode($rows->map(fn ($r) => [
  'tingkat_wilayah' => $r->tingkat_wilayah,
  'wilayah' => $r->wilayah,
  'tahun' => (int) $r->tahun,
  'curah_hujan_estimasi_mm' => (float) $r->curah_hujan_estimasi_mm,
  'jumlah_lokasi_stasiun' => (int) $r->jumlah_stasiun_pengamat,
  'status_estimasi' => $r->status_estimasi,
])->all());
`;
const estimates = JSON.parse(execFileSync('php', ['-r', estimatesPhp.replace(/\r?\n/g, ' ')], {
  cwd: projectRoot,
  encoding: 'utf8',
  maxBuffer: 50 * 1024 * 1024
}));

assert.equal(allRecords.length, 1430, 'Total rainfallRecords harus 1430');
assert.ok(Array.isArray(estimates), 'areaRainfallEstimates tetap tersedia di API backend');
const yearsIgnoringIdw = extractAllAvailableYears({ areaRainfallEstimates: [{ tahun: 2099 }] }, {}, {});
assert.ok(! yearsIgnoringIdw.includes('2099'), 'Selector tahun global tidak boleh memakai tahun IDW');

const normKey = (s) => String(s || '').toLowerCase().replace(/[^a-z0-9]/g, '');
const getValid = (r) => {
  if (!r) return null;
  if (String(r.status_data || '').trim().toLowerCase() === 'tidakada') return null;
  if (r.curah_hujan_mm === null || r.curah_hujan_mm === undefined || r.curah_hujan_mm === '') return null;
  const n = Number(r.curah_hujan_mm);
  return Number.isFinite(n) ? n : null;
};
const computeMean = (recs) => {
  const vals = recs.map(getValid).filter(v => v !== null);
  if (vals.length === 0) return null;
  return Number((vals.reduce((a, b) => a + b, 0) / vals.length).toFixed(1));
};

const years = ['2021', '2022', '2023', '2024', '2025'];

// Skenario 1 & 2: Kabupaten Bantul + Rata-rata 9 Stasiun (2021-2025) harus persis sama dengan Tahap 4B
const spatial9Series = years.map(yr => {
  const recs = allRecords.filter(r => r.is_spatial_station === true && Number(r.tahun) === Number(yr) && r.jenis_periode === 'TAHUNAN');
  return computeMean(recs);
});
assert.deepEqual(spatial9Series, [2603.1, 3121.4, 1268.7, 2005.5, 2473.0], 'Deret 9 stasiun spasial Kabupaten Bantul harus cocok 100% dengan backend Tahap 4B');

// Skenario 3: Validasi label dinamis & larangan tren buatan untuk Kapanewon tanpa mapping
const homeVue = fs.readFileSync(path.join(projectRoot, 'resources/js/pages/HomeView.vue'), 'utf8');
const rainfallVue = fs.readFileSync(path.join(projectRoot, 'resources/js/pages/RainfallView.vue'), 'utf8');
assert.ok(homeVue.includes('Rata-rata Stasiun Spasial Kabupaten Bantul'), 'HomeView harus memuat label Kabupaten');
assert.ok(homeVue.includes('Tren Observasi Stasiun — Kapanewon '), 'HomeView harus memuat label Kapanewon');
assert.ok(homeVue.includes('Tren Observasi Kapanewon '), 'HomeView harus memuat label Kalurahan konteks Kapanewon');
assert.ok(rainfallVue.includes('Rata-rata Stasiun Spasial Kabupaten Bantul'), 'RainfallView harus memuat label Kabupaten');
assert.ok(rainfallVue.includes('Tren Observasi Stasiun — Kapanewon '), 'RainfallView harus memuat label Kapanewon');
assert.ok(rainfallVue.includes('Tren Observasi Kapanewon '), 'RainfallView harus memuat label Kalurahan konteks Kapanewon');

// Skenario 4: Kalurahan Jambidan + Estimasi IDW 2025 (terpisah dari tren 2021-2025)
const jambidanIdw = estimates.find(e => e.tingkat_wilayah === 'KALURAHAN' && normKey(e.wilayah) === 'jambidan' && Number(e.tahun) === 2025);
assert.ok(jambidanIdw, 'Estimasi IDW 2025 untuk Kalurahan Jambidan harus tersedia');
assert.equal(Number(jambidanIdw.tahun), 2025);
assert.ok(Math.abs(Number(jambidanIdw.curah_hujan_estimasi_mm) - 2394.85) < 0.05, `IDW Jambidan 2025 harus ~2394.85, dapat ${jambidanIdw.curah_hujan_estimasi_mm}`);
assert.equal(jambidanIdw.status_estimasi, 'ESTIMASI_SPASIAL_TIDAK_RESMI');

// Skenario 5: Kapanewon dengan mapping tervalidasi (Bantul, Jetis, Kasihan, Pandak, Sewon)
for (const kap of ['Bantul', 'Jetis', 'Kasihan', 'Pandak', 'Sewon']) {
  const kapRecs = allRecords.filter(r => r.kapanewon && normKey(r.kapanewon) === normKey(kap));
  assert.ok(kapRecs.length > 0, `Kapanewon ${kap} harus memiliki stasiun tervalidasi`);
}
const bantulIds = new Set(allRecords.filter(r => normKey(r.kapanewon) === 'bantul').map(r => r.base_id_data));
assert.ok(bantulIds.has('1.03.0008') && bantulIds.has('9.29.0010'), 'Kapanewon Bantul harus mencakup Ringinharjo (1.03.0008) dan BPP Bantul (9.29.0010)');

// Skenario 6 & 7: Stasiun Sedayu (1.03.0017) 2025 NULL & terisolasi dari BPP Sedayu (9.29.0008)
const sedayu2025 = allRecords.find(r => r.base_id_data === '1.03.0017' && r.tahun === 2025 && r.jenis_periode === 'TAHUNAN');
const bppSedayu2025 = allRecords.find(r => r.base_id_data === '9.29.0008' && r.tahun === 2025 && r.jenis_periode === 'TAHUNAN');
assert.equal(sedayu2025.curah_hujan_mm, null, 'Stasiun Sedayu 2025 harus null');
assert.equal(Number(bppSedayu2025.curah_hujan_mm), 2123.0, 'BPP Sedayu 2025 harus 2123.0 mm dan terpisah');

// Skenario 8: Data NULL dan nilai 0.0 eksplisit
const zeroRecs = allRecords.filter(r => r.curah_hujan_mm === 0);
const nullRecs = allRecords.filter(r => r.curah_hujan_mm === null);
assert.equal(zeroRecs.length, 111, 'Nilai 0.0 eksplisit harus dipertahankan (111 record)');
assert.equal(nullRecs.length, 366, 'Nilai NULL harus dipertahankan (366 record)');

// Skenario 9: Simulasi filter geografis berjenjang (Kabupaten -> Kapanewon -> Kalurahan konteks Kapanewon -> Kapanewon tanpa stasiun)
const simulateScope = (kap, kal, mode = 'auto') => {
  const isRegion = kap !== 'all';
  const useSpatial9 = mode === 'spatial9' || (mode === 'auto' && !isRegion);
  const subset = allRecords.filter(r => {
    if (useSpatial9) return r.is_spatial_station === true;
    if (isRegion) return r.kapanewon && normKey(r.kapanewon) === normKey(kap);
    return true;
  });
  if (!useSpatial9 && isRegion && subset.length === 0) {
    return null; // Kapanewon tanpa mapping tervalidasi tidak boleh diberi tren buatan
  }
  return years.map(yr => computeMean(subset.filter(r => Number(r.tahun) === Number(yr) && r.jenis_periode === 'TAHUNAN')));
};

const sKab = simulateScope('all', 'all', 'auto');
const sJambidanKonteks = simulateScope('Banguntapan', 'Jambidan', 'auto');
const sBanguntapanKalKonteks = simulateScope('Banguntapan', 'Banguntapan', 'auto');
const sJambidanSpatial9 = simulateScope('Banguntapan', 'Jambidan', 'spatial9');
const sJetis = simulateScope('Jetis', 'all', 'auto');
const sImogiri = simulateScope('Imogiri', 'all', 'auto');
const sKabAgain = simulateScope('all', 'all', 'auto');

assert.deepEqual(sKab, [2603.1, 3121.4, 1268.7, 2005.5, 2473.0]);
assert.deepEqual(sJambidanKonteks, sBanguntapanKalKonteks, 'Dua Kalurahan dalam Kapanewon yang sama memiliki tren konteks identik');
assert.deepEqual(sJambidanSpatial9, spatial9Series, 'Mode Rata-rata 9 Stasiun Kabupaten tetap berfungsi saat Kalurahan dipilih');
assert.notDeepEqual(sJetis, sKab, 'Kapanewon Jetis harus berbeda dari agregasi seluruh Kabupaten');
assert.equal(sImogiri, null, 'Kapanewon Imogiri tanpa stasiun tervalidasi tidak boleh diberi tren buatan');
assert.deepEqual(sKabAgain, sKab, 'Kembali ke Kabupaten Bantul harus konsisten');

console.log(JSON.stringify({
  status: 'PASS',
  scenarios_verified: 9,
  kabupaten_spatial9_series: sKab,
  jambidan_parent_banguntapan_series: sJambidanKonteks,
  jetis_series: sJetis,
  imogiri_unvalidated: sImogiri,
  jambidan_idw_2025_mm: Number(jambidanIdw.curah_hujan_estimasi_mm)
}, null, 2));
