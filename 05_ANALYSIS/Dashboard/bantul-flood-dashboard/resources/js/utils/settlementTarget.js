import { normKey } from './formatters.js';
import { summarizeSettlementYear } from './periodMetadata.js';

/**
 * Normalisasi tahun ke string 4 digit (atau string angka valid).
 * Satu titik konversi untuk seluruh alur target permukiman.
 */
export function normalizeSettlementYear(value) {
  if (value === null || value === undefined || value === '') return '';
  const year = Number(value);

  return Number.isInteger(year) && year > 0 ? String(year) : '';
}

/**
 * Satu sumber aturan validitas nilai permukiman.
 * Nol dan angka negatif tetap valid secara numerik (perilaku lama dipertahankan);
 * null, string kosong, dan non-numerik tidak valid.
 */
function isValidSettlementValue(value) {
  if (value === undefined || value === null || value === '') return false;

  return Number.isFinite(Number(value));
}

/**
 * Tahun yang memiliki minimal satu nilai permukiman valid.
 *
 * @param {Array} longRows baris panjang Kapanewon
 * @returns {string[]} tahun sebagai string, urut kronologis
 */
export function extractSettlementDataYears(longRows = []) {
  const years = new Set();
  for (const row of longRows ?? []) {
    const year = Number(row?.tahun);
    if (! Number.isInteger(year)) continue;
    if (! isValidSettlementValue(row?.luas_permukiman_raw)) continue;

    years.add(year);
  }

  // Urut numerik (kronologis), lalu normalisasi ke string.
  return [...years].sort((a, b) => a - b).map((year) => normalizeSettlementYear(year));
}

/**
 * Ringkasan tahun target permukiman pada scope Kapanewon tertentu.
 *
 * @param {Object} options
 * @param {Array} options.longRows
 * @param {string|number|null} options.targetYear
 * @param {string|number} options.latestYear
 * @param {string[]} options.scopeKapanewon
 * @returns {{tahun: string, sumHa: ?number, validCount: number, totalCount: number, coverage: number, pending: string[], hasData: boolean, status: 'FULL'|'PARTIAL'|'NO_DATA'}}
 */
export function buildSettlementTargetSummary({
  longRows = [],
  targetYear = null,
  latestYear = '',
  scopeKapanewon = []
} = {}) {
  const tahun = String(targetYear ?? latestYear ?? '').trim();
  const scope = (scopeKapanewon ?? []).map((name) => String(name).trim()).filter(Boolean);
  const scopeNorm = new Set(scope.map(normKey));

  const rows = (longRows ?? []).filter(
    (row) => String(row?.tahun ?? '') === tahun
      && scopeNorm.has(normKey(row?.wilayah || row?.namobj || row?.kapanewon))
  );

  const summary = summarizeSettlementYear(rows, tahun, scope.length);
  const validNorm = new Set(summary.validNames.map(normKey));
  const pending = scope.filter((name) => ! validNorm.has(normKey(name)));

  const status = ! summary.hasData
    ? 'NO_DATA'
    : (summary.validCount >= scope.length && scope.length > 0 ? 'FULL' : 'PARTIAL');

  return {
    tahun,
    sumHa: summary.hasData ? summary.sumHa : null,
    validCount: summary.validCount,
    totalCount: scope.length,
    coverage: scope.length > 0 ? Number(((summary.validCount / scope.length) * 100).toFixed(1)) : 0,
    pending,
    hasData: summary.hasData,
    status
  };
}

/**
 * Tahun default berdasarkan cakupan Kapanewon:
 * tahun terbaru yang memiliki minimal satu nilai valid pada scope.
 *
 * @param {Array} longRows
 * @param {string[]} scopeKapanewon
 * @returns {string} tahun, atau '' bila tidak ada data
 */
export function resolveScopeDefaultYear(longRows = [], scopeKapanewon = []) {
  const scope = new Set((scopeKapanewon ?? []).map(normKey));
  if (scope.size === 0) return '';

  const years = new Set();
  for (const row of longRows ?? []) {
    if (! scope.has(normKey(row?.wilayah || row?.namobj || row?.kapanewon))) continue;
    if (! isValidSettlementValue(row?.luas_permukiman_raw)) continue;

    const year = Number(row?.tahun);
    if (Number.isInteger(year)) years.add(year);
  }

  return years.size > 0 ? normalizeSettlementYear(Math.max(...years)) : '';
}

/**
 * Pilihan eksplisit pengguna dipertahankan; jika tidak ada, pakai default scope.
 * Tahun eksplisit yang tidak berdata tetap dipertahankan (menghasilkan NO_DATA).
 */
export function resolveEffectiveTargetYear(explicitYear = null, scopeDefaultYear = '') {
  const explicit = String(explicitYear ?? '').trim();
  if (explicit !== '') return explicit;

  return String(scopeDefaultYear ?? '').trim();
}

/**
 * Peran live region untuk alert NO_DATA.
 * Null bila sudah ada peringatan availability (mencegah pengumuman ganda).
 */
export function resolveNoDataLiveRole(availability = '') {
  return ['UNAVAILABLE_GLOBAL', 'UNAVAILABLE_SCOPE'].includes(String(availability))
    ? null
    : 'alert';
}

/**
 * Nilai state untuk pilihan dropdown:
 * memilih tahun default scope berarti kembali ke mode otomatis (`null`).
 */
export function resolveSelectedTargetYear(value = '', scopeDefaultYear = '') {
  const year = normalizeSettlementYear(value) || String(value ?? '').trim();
  if (year === '') return null;

  return year === String(scopeDefaultYear ?? '').trim() ? null : year;
}

/**
 * Apakah tahun memiliki minimal satu nilai valid pada scope Kapanewon.
 */
export function hasSettlementDataForYear(longRows = [], year = '', scopeKapanewon = []) {
  const targetYear = normalizeSettlementYear(year);
  if (targetYear === '') return false;

  const scope = new Set((scopeKapanewon ?? []).map(normKey));
  if (scope.size === 0) return false;

  return (longRows ?? []).some((row) => {
    if (normalizeSettlementYear(row?.tahun) !== targetYear) return false;
    if (! scope.has(normKey(row?.wilayah || row?.namobj || row?.kapanewon))) return false;

    return isValidSettlementValue(row?.luas_permukiman_raw);
  });
}

/**
 * Klasifikasi ketersediaan tahun eksplisit:
 * DEFAULT (belum dipilih), AVAILABLE, UNAVAILABLE_GLOBAL, UNAVAILABLE_SCOPE.
 */
export function classifyTargetYearAvailability({
  explicitYear = null,
  dataYears = [],
  longRows = [],
  scopeKapanewon = []
} = {}) {
  const explicitRaw = String(explicitYear ?? '').trim();
  if (explicitRaw === '') return 'DEFAULT';

  const explicit = normalizeSettlementYear(explicitRaw) || explicitRaw;
  const globalYears = new Set(
    (dataYears ?? [])
      .map((year) => normalizeSettlementYear(year))
      .filter(Boolean)
  );
  if (! globalYears.has(explicit)) return 'UNAVAILABLE_GLOBAL';

  return hasSettlementDataForYear(longRows, explicit, scopeKapanewon) ? 'AVAILABLE' : 'UNAVAILABLE_SCOPE';
}

/**
 * Opsi dropdown tahun: seluruh tahun kabupaten dipertahankan, dengan anotasi
 * bila tahun tidak memiliki data pada cakupan Kapanewon aktif.
 * Opsi beranotasi tetap dapat dipilih agar UNAVAILABLE_SCOPE/NO_DATA terlihat.
 *
 * @returns {Array<{value: string, label: string, availableInScope: boolean}>}
 */
export function buildSettlementYearOptions({
  dataYears = [],
  longRows = [],
  scopeKapanewon = []
} = {}) {
  const years = [...new Set(
    (dataYears ?? [])
      .map((year) => normalizeSettlementYear(year))
      .filter(Boolean)
  )].sort((a, b) => Number(a) - Number(b));

  return years.map((year) => {
    const availableInScope = hasSettlementDataForYear(longRows, year, scopeKapanewon);

    return {
      value: year,
      availableInScope,
      label: availableInScope ? year : `${year} (Tidak tersedia pada cakupan)`
    };
  });
}

/**
 * Catatan bila tahun target berada di luar rentang tabel historis.
 * Mengembalikan string kosong bila target di dalam rentang / data tidak valid.
 */
export function buildTargetOutsideRangeNote(targetYear = '', displayYears = []) {
  const target = normalizeSettlementYear(targetYear) || String(targetYear ?? '').trim();
  const years = (displayYears ?? [])
    .map((year) => normalizeSettlementYear(year))
    .filter(Boolean)
    .sort((a, b) => Number(a) - Number(b));

  if (target === '' || years.length === 0) return '';

  const numericTarget = Number(target);
  if (! Number.isFinite(numericTarget)) return '';

  const first = years[0];
  const last = years[years.length - 1];
  if (numericTarget >= Number(first) && numericTarget <= Number(last)) return '';

  return `Tahun target ${target} berada di luar rentang tabel historis (${first}–${last}).`;
}

/**
 * Nilai select: jangan menampilkan tahun basi yang tidak ada pada opsi.
 */
export function resolveTargetSelectValue(availability = 'DEFAULT', effectiveYear = '') {
  return availability === 'UNAVAILABLE_GLOBAL' ? '' : String(effectiveYear ?? '');
}

/**
 * Istilah status yang mudah dipahami.
 *
 * @param {string} status FULL | PARTIAL | NO_DATA
 * @returns {'Lengkap'|'Sebagian'|'Tidak tersedia'}
 */
export function settlementStatusLabel(status) {
  const normalized = String(status ?? '').toUpperCase();
  if (normalized === 'FULL') return 'Lengkap';
  if (normalized === 'PARTIAL') return 'Sebagian';

  return 'Tidak tersedia';
}

/**
 * Catatan pending untuk hero (tahun target), dengan label tahun eksplisit.
 *
 * @param {string} tahun
 * @param {number} totalCount
 * @param {string[]} pending
 * @returns {string}
 */
export function settlementPendingNote(tahun = '', totalCount = 0, pending = []) {
  const total = Number(totalCount ?? 0);
  const year = String(tahun ?? '').trim();
  const list = pending ?? [];

  if (total === 0) return 'Tidak ada Kapanewon dalam cakupan';
  if (list.length === 0) return `Seluruh ${total} Kapanewon pada ${year || 'tahun target'} terdata`;

  const names = list.length <= 4 ? `: ${list.join(', ')}` : '';

  return `${year || 'Tahun target'}: ${list.length} Kapanewon belum tersedia${names}`;
}
