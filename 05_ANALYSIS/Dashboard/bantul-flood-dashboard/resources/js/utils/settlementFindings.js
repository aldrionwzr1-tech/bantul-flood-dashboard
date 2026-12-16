import { normKey } from './formatters.js';

/**
 * Temuan historis permukiman untuk scope wilayah tertentu.
 * Menggunakan tahun yang ditampilkan; tahun terakhir yang parsial tidak dipakai
 * untuk perbandingan perubahan.
 */
export function buildSettlementFindings({
  longRows = [],
  scopeName = '',
  years = []
} = {}) {
  const sortedYears = [...new Set((years ?? []).map(String))]
    .filter((y) => /^\d{4}$/.test(y))
    .sort((a, b) => Number(a) - Number(b));

  const scopeNorm = scopeName === '' ? null : normKey(scopeName);
  const rows = (longRows ?? []).filter((r) => {
    if (scopeNorm === null) return true;
    return normKey(r?.wilayah || r?.namobj || r?.kapanewon) === scopeNorm;
  });

  const valueFor = (year) => {
    const valid = rows.filter((r) => String(r?.tahun) === String(year)
      && r?.luas_permukiman_raw !== undefined
      && r?.luas_permukiman_raw !== null
      && r?.luas_permukiman_raw !== ''
      && Number.isFinite(Number(r.luas_permukiman_raw)));
    if (valid.length === 0) return null;

    return Number(valid.reduce((acc, r) => acc + Number(r.luas_permukiman_raw || 0), 0).toFixed(2));
  };

  const firstYear = sortedYears[0] ?? '';
  const secondYear = sortedYears[1] ?? '';
  const lastFullYear = sortedYears.length >= 2 ? sortedYears[sortedYears.length - 2] : '';

  const firstVal = firstYear ? valueFor(firstYear) : null;
  const secondVal = secondYear ? valueFor(secondYear) : null;
  const lastFullVal = lastFullYear ? valueFor(lastFullYear) : null;

  const changeHa = firstVal !== null && lastFullVal !== null
    ? Number((lastFullVal - firstVal).toFixed(2))
    : null;
  const changePct = changeHa !== null && firstVal > 0
    ? Number(((changeHa / firstVal) * 100).toFixed(2))
    : null;

  const anomalyHa = firstVal !== null && secondVal !== null
    ? Number((secondVal - firstVal).toFixed(2))
    : null;
  const anomalyPct = anomalyHa !== null && firstVal > 0
    ? Number(((anomalyHa / firstVal) * 100).toFixed(2))
    : null;

  return {
    scopeName: scopeName || 'Kabupaten Bantul',
    firstYear,
    secondYear,
    lastFullYear,
    firstVal,
    secondVal,
    lastFullVal,
    changeHa,
    changePct,
    anomalyHa,
    anomalyPct
  };
}
