/**
 * formatters.js
 * Utilitas pemformatan teks, angka, dan tanggal standar Indonesia (id-ID)
 * untuk Bantul Flood Intelligence Dashboard.
 * 
 * Modul ini murni independen dari state Vue, Leaflet, dan DOM.
 */

/**
 * Normalisasi string kunci wilayah (Kapanewon, Kalurahan, Stasiun)
 * dengan menghapus semua spasi dan mengubah huruf menjadi huruf kecil.
 * 
 * @param {string|null|undefined} str 
 * @returns {string}
 */
export function normKey(str) {
  return String(str || '')
    .replace(/\s+/g, '')
    .toLowerCase();
}

/**
 * Format angka ke standar Indonesia (titik sebagai pemisah ribuan, koma sebagai desimal).
 * 
 * @param {number|string|null|undefined} val Nilai numerik
 * @param {number} [decimals=2] Jumlah digit desimal (default: 2)
 * @returns {string} String terformat atau '-' jika null/undefined/NaN
 */
export function formatNumber(val, decimals = 2) {
  if (val === null || val === undefined || val === '' || Number.isNaN(Number(val))) {
    return '-';
  }
  return new Intl.NumberFormat('id-ID', {
    minimumFractionDigits: decimals,
    maximumFractionDigits: decimals
  }).format(Number(val));
}

/**
 * Format tanggal ISO / timestamp ke representasi teks bahasa Indonesia (misal: "30 September 2026").
 * 
 * @param {string|Date|null|undefined} val Tanggal ISO atau Date object
 * @param {string} [fallback='Waktu pembaruan belum diketahui'] Fallback jika nilai tidak valid
 * @returns {string}
 */
export function formatDate(val, fallback = 'Waktu pembaruan belum diketahui') {
  if (!val) return fallback;
  const parsed = new Date(val);
  if (Number.isNaN(parsed.getTime())) return fallback;
  return new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'long',
    year: 'numeric'
  }).format(parsed);
}

/**
 * Hitung persentase secara aman dan kembalikan string terformat dengan koma desimal.
 * 
 * @param {number} num Pembilang
 * @param {number} total Penyebut
 * @param {number} [decimals=1] Jumlah digit desimal (default: 1)
 * @returns {string}
 */
export function formatPercentage(num, total, decimals = 1) {
  const n = Number(num);
  const t = Number(total);
  if (!t || Number.isNaN(n) || Number.isNaN(t)) {
    return '0,' + '0'.repeat(decimals);
  }
  const pct = (n / t) * 100;
  return pct.toFixed(decimals).replace('.', ',');
}

/**
 * Daftar nama bulan standar dalam Bahasa Indonesia (12 bulan).
 */
export const MONTH_NAMES = [
  'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
  'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
];
