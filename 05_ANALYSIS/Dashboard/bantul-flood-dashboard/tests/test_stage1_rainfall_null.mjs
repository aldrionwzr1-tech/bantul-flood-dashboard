/**
 * Test Stage 1 — Integritas Pengolahan NULL & Nilai Nol pada RainfallView.vue
 */
import { readFileSync } from 'fs';
import { dirname, join } from 'path';
import { fileURLToPath } from 'url';
import { formatNumber } from '../resources/js/utils/formatters.js';

const __filename = fileURLToPath(import.meta.url);
const __dirname = dirname(__filename);

const vuePath = join(__dirname, '..', 'resources', 'js', 'pages', 'RainfallView.vue');
const vueSource = readFileSync(vuePath, 'utf-8');

let passed = 0;
let failed = 0;

function assert(cond, label) {
  if (cond) {
    console.log(`  ✅ PASS  ${label}`);
    passed++;
  } else {
    console.error(`  ❌ FAIL  ${label}`);
    failed++;
  }
}

// 1. Verifikasi keberadaan perbaikan pada kode sumber RainfallView.vue
console.log('=== STAGE 1 FRONTEND SOURCE & LOGIC VERIFICATION ===');
assert(vueSource.includes('function getValidRainfallValue(record)'), 'RainfallView.vue memiliki helper getValidRainfallValue');
assert(vueSource.includes('function computeMeanFromRecords(records)'), 'RainfallView.vue memiliki helper computeMeanFromRecords');
assert(vueSource.includes("String(record.status_data || '').trim().toLowerCase() === 'tidakada'"), 'RainfallView.vue mengecualikan status_data tidakada');
assert(vueSource.includes('spanGaps: false'), 'RainfallView.vue memutus garis grafik pada data kosong (spanGaps: false)');
assert(vueSource.includes('Tidak tersedia'), 'RainfallView.vue menampilkan label Tidak tersedia untuk data kosong');
assert(!vueSource.includes('Number(b.curah_hujan_mm || 0)'), 'RainfallView.vue tidak lagi mengonversi null ke 0 dalam reduce');

// 2. Uji logika identik dengan implementasi di RainfallView.vue
function getValidRainfallValue(record) {
  if (!record) return null;
  if (String(record.status_data || '').trim().toLowerCase() === 'tidakada') {
    return null;
  }
  const raw = record.curah_hujan_mm;
  if (raw === null || raw === undefined || raw === '') {
    return null;
  }
  const num = Number(raw);
  return Number.isFinite(num) ? num : null;
}

function computeMeanFromRecords(records) {
  const validVals = records.map(r => getValidRainfallValue(r)).filter(v => v !== null);
  if (validVals.length === 0) return null;
  const sum = validVals.reduce((acc, v) => acc + v, 0);
  return Number((sum / validVals.length).toFixed(1));
}

// Skenario A: Stasiun dengan 6 bulan valid (2 bulan 0.0 valid, 4 bulan positif) dan 6 bulan NULL -> pembagi harus 6, bukan 12
const sampleRecords = [
  { nama_stasiun: 'Stasiun Uji', tahun: 2024, bulan: 1, jenis_periode: 'BULANAN', curah_hujan_mm: 300, status_data: 'tetap' },
  { nama_stasiun: 'Stasiun Uji', tahun: 2024, bulan: 2, jenis_periode: 'BULANAN', curah_hujan_mm: 200, status_data: 'tetap' },
  { nama_stasiun: 'Stasiun Uji', tahun: 2024, bulan: 3, jenis_periode: 'BULANAN', curah_hujan_mm: 100, status_data: 'tetap' },
  { nama_stasiun: 'Stasiun Uji', tahun: 2024, bulan: 4, jenis_periode: 'BULANAN', curah_hujan_mm: 0, status_data: 'tetap' }, // 0 valid
  { nama_stasiun: 'Stasiun Uji', tahun: 2024, bulan: 5, jenis_periode: 'BULANAN', curah_hujan_mm: 0, status_data: 'tetap' }, // 0 valid
  { nama_stasiun: 'Stasiun Uji', tahun: 2024, bulan: 6, jenis_periode: 'BULANAN', curah_hujan_mm: 600, status_data: 'tetap' },
  { nama_stasiun: 'Stasiun Uji', tahun: 2024, bulan: 7, jenis_periode: 'BULANAN', curah_hujan_mm: null, status_data: 'tidakada' },
  { nama_stasiun: 'Stasiun Uji', tahun: 2024, bulan: 8, jenis_periode: 'BULANAN', curah_hujan_mm: null, status_data: 'tidakada' },
  { nama_stasiun: 'Stasiun Uji', tahun: 2024, bulan: 9, jenis_periode: 'BULANAN', curah_hujan_mm: null, status_data: 'tidakada' },
  { nama_stasiun: 'Stasiun Uji', tahun: 2024, bulan: 10, jenis_periode: 'BULANAN', curah_hujan_mm: null, status_data: 'tidakada' },
  { nama_stasiun: 'Stasiun Uji', tahun: 2024, bulan: 11, jenis_periode: 'BULANAN', curah_hujan_mm: null, status_data: 'tidakada' },
  { nama_stasiun: 'Stasiun Uji', tahun: 2024, bulan: 12, jenis_periode: 'BULANAN', curah_hujan_mm: 0, status_data: 'tidakada' }, // 0 dengan status tidakada harus diabaikan
];

const validVals = sampleRecords.map(getValidRainfallValue).filter(v => v !== null);
assert(validVals.length === 6, `Jumlah observasi valid harus 6 (bukan 12): actual=${validVals.length}`);
// Sum = 300+200+100+0+0+600 = 1200; Mean = 1200 / 6 = 200.0 (jika pembagi 12 akan salah jadi 100.0)
const mean = computeMeanFromRecords(sampleRecords);
assert(mean === 200.0, `Rata-rata stasiun harus 200.0 (pembagi 6 bulan valid): actual=${mean}`);

// Skenario B: Tahun tanpa data valid sama sekali harus menghasilkan null (bukan 0)
const emptyYearRecs = [
  { nama_stasiun: 'BPP Kretek', tahun: 2023, jenis_periode: 'TAHUNAN', curah_hujan_mm: null, status_data: 'tidakada' },
  { nama_stasiun: 'BPP Kretek', tahun: 2023, jenis_periode: 'TAHUNAN', curah_hujan_mm: 0, status_data: 'tidakada' },
];
const emptyMean = computeMeanFromRecords(emptyYearRecs);
assert(emptyMean === null, `Tahun dengan seluruh record NULL/tidakada harus mengembalikan null: actual=${emptyMean}`);

// Skenario C: Bulan kemarau benar-benar 0.0 (tetap) harus menghasilkan 0 (bukan null) dan diformat '0,0'
const dryMonthRecs = [
  { nama_stasiun: 'Stasiun Dlingo', tahun: 2023, bulan: 8, jenis_periode: 'BULANAN', curah_hujan_mm: 0, status_data: 'tetap' },
  { nama_stasiun: 'Stasiun Gedongan', tahun: 2023, bulan: 8, jenis_periode: 'BULANAN', curah_hujan_mm: 0, status_data: 'tetap' },
];
const dryMean = computeMeanFromRecords(dryMonthRecs);
assert(dryMean === 0, `Bulan dengan seluruh record 0.0 berstatus tetap harus menghasilkan 0: actual=${dryMean}`);
assert(formatNumber(dryMean, 1) === '0,0', `formatNumber(0, 1) harus '0,0': actual=${formatNumber(dryMean, 1)}`);
assert(formatNumber(emptyMean, 1) === '-', `formatNumber(null, 1) harus '-': actual=${formatNumber(emptyMean, 1)}`);

console.log(`\nHASIL: ${passed} PASS, ${failed} FAIL`);
if (failed > 0) process.exit(1);
