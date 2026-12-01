/**
 * riskCalculators.js
 * Utilitas kalkulasi dan evaluasi tingkat risiko banjir standar Kabupaten Bantul.
 * 
 * Aturan Pembakuan Skor & Kategori:
 * - Tinggi:  skor_trisk >= 3 atau trisk >= 5  (Skor 3 / TRISK 5–6) -> #E53935
 * - Sedang:  skor_trisk === 2 atau trisk === 4 (Skor 2 / TRISK 4)   -> #FB8C00
 * - Rendah:  selain kondisi di atas            (Skor 1 / TRISK 2–3) -> #FDD835
 * 
 * Modul ini murni independen dari state Vue, Leaflet, dan DOM.
 */

/**
 * Daftar kategori risiko standar resmi WFS Geoportal Bantul (3 Kelas Utama).
 */
export const AVAILABLE_RISK_CATEGORIES = [
  { id: 'Tinggi', label: 'Tinggi', scoreDesc: 'Skor ≥ 3 / TRISK 5–6', dotClass: 'dot-high', color: '#E53935', count: 107 },
  { id: 'Sedang', label: 'Sedang', scoreDesc: 'Skor 2 / TRISK 4', dotClass: 'dot-medium', color: '#FB8C00', count: 15 },
  { id: 'Rendah', label: 'Rendah', scoreDesc: 'Skor 1 / TRISK 2–3', dotClass: 'dot-low', color: '#FDD835', count: 127 }
];

/**
 * Menentukan kategori risiko ('Tinggi', 'Sedang', 'Rendah') dari atribut data atau objek record.
 * 
 * @param {Object|null|undefined} itemOrProps Objek yang memuat properti `skor_trisk` dan/atau `trisk`
 * @returns {'Tinggi'|'Sedang'|'Rendah'}
 */
export function getRiskCategory(itemOrProps) {
  if (!itemOrProps || typeof itemOrProps !== 'object') {
    return 'Rendah';
  }
  const trisk = Number(itemOrProps.trisk);
  const skor = Number(itemOrProps.skor_trisk);
  if (skor >= 3 || trisk >= 5) return 'Tinggi';
  if (skor === 2 || trisk === 4) return 'Sedang';
  return 'Rendah';
}

/**
 * Menghitung skor numerik risiko (1, 2, atau 3) dari objek record.
 * 
 * @param {Object|null|undefined} itemOrProps
 * @returns {number}
 */
export function getRiskScore(itemOrProps) {
  if (!itemOrProps || typeof itemOrProps !== 'object') {
    return 1;
  }
  const skor = Number(itemOrProps.skor_trisk);
  if (skor >= 1 && skor <= 3) {
    return skor;
  }
  const trisk = Number(itemOrProps.trisk);
  if (trisk >= 5) return 3;
  if (trisk >= 4) return 2;
  return 1;
}

/**
 * Mendapatkan class badge CSS sesuai kategori atau skor risiko.
 * 
 * @param {string|number} scoreOrCategory Kategori ('Tinggi'|'Sedang'|'Rendah') atau skor numerik (3|2|1)
 * @returns {string} Class CSS (misal: 'badge-risk-high', 'badge-risk-medium', 'badge-risk-verylow')
 */
export function getRiskBadgeClass(scoreOrCategory) {
  const s = typeof scoreOrCategory === 'number'
    ? scoreOrCategory
    : (scoreOrCategory === 'Tinggi' ? 3 : scoreOrCategory === 'Sedang' ? 2 : 1);
  if (s >= 3) return 'badge-risk-high';
  if (s === 2) return 'badge-risk-medium';
  return 'badge-risk-verylow';
}

/**
 * Mendapatkan warna heksadesimal standar sesuai kategori atau skor risiko.
 * 
 * @param {string|number} scoreOrCategory
 * @returns {string} Hex color code
 */
export function getRiskColor(scoreOrCategory) {
  const kat = typeof scoreOrCategory === 'string'
    ? scoreOrCategory
    : (scoreOrCategory >= 3 ? 'Tinggi' : scoreOrCategory === 2 ? 'Sedang' : 'Rendah');
  if (kat === 'Tinggi') return '#E53935';
  if (kat === 'Sedang') return '#FB8C00';
  return '#FDD835';
}

/**
 * Mendapatkan warna stroke/border heksadesimal standar sesuai kategori atau skor risiko.
 * 
 * @param {string|number} scoreOrCategory
 * @returns {string} Hex color code
 */
export function getRiskStrokeColor(scoreOrCategory) {
  const kat = typeof scoreOrCategory === 'string'
    ? scoreOrCategory
    : (scoreOrCategory >= 3 ? 'Tinggi' : scoreOrCategory === 2 ? 'Sedang' : 'Rendah');
  if (kat === 'Tinggi') return '#7F1D1D';
  if (kat === 'Sedang') return '#C2410C';
  return '#B45309';
}
