/**
 * Utilitas ekstraksi tahun, rentang periode, dan metadata dinamis dari payload API /api/dashboard.
 * Menghindari hardcode daftar tahun (mis. 2021–2025 atau 2020–2024) di komponen frontend.
 */

import { normKey } from './formatters.js';

export function extractRainfallYears(sources = {}, analytics = {}) {
  const years = new Set();

  (analytics?.annual ?? []).forEach((r) => {
    const y = Number(r?.tahun);
    if (Number.isInteger(y) && y >= 2000) years.add(String(y));
  });

  (sources?.annual ?? []).forEach((r) => {
    const y = Number(r?.tahun);
    if (Number.isInteger(y) && y >= 2000) years.add(String(y));
  });

  (sources?.rainfallRecords ?? []).forEach((r) => {
    const y = Number(r?.tahun);
    const val = r?.curah_hujan_mm;
    if (Number.isInteger(y) && y >= 2000 && val !== null && val !== undefined && val !== '') {
      years.add(String(y));
    }
  });

  return Array.from(years).sort((a, b) => Number(a) - Number(b));
}

export function extractSettlementYears(sources = {}, analytics = {}, geospatial = {}) {
  const years = new Set();

  (analytics?.settlement ?? sources?.settlement ?? []).forEach((r) => {
    const y = Number(r?.tahun);
    if (Number.isInteger(y) && y >= 2000) years.add(String(y));
  });

  (sources?.settlementKapanewonLong ?? []).forEach((r) => {
    const y = Number(r?.tahun);
    const raw = r?.luas_permukiman_raw ?? r?.luas;
    if (Number.isInteger(y) && y >= 2000 && raw !== null && raw !== undefined && raw !== '') {
      years.add(String(y));
    }
  });

  (geospatial?.kapanewon?.features ?? []).forEach((f) => {
    const props = f?.properties ?? {};
    Object.keys(props).forEach((key) => {
      const m = /^tahun_(\d{4})$/.exec(key);
      if (m && props[key] !== null && props[key] !== undefined && props[key] !== '') {
        years.add(m[1]);
      }
    });
  });

  return Array.from(years).sort((a, b) => Number(a) - Number(b));
}

export function extractAllAvailableYears(sources = {}, analytics = {}, geospatial = {}) {
  const years = new Set([
    ...extractRainfallYears(sources, analytics),
    ...extractSettlementYears(sources, analytics, geospatial)
  ]);

  (sources?.areaRainfallEstimates ?? []).forEach((r) => {
    const y = Number(r?.tahun);
    if (Number.isInteger(y) && y >= 2000) years.add(String(y));
  });

  // Tahun pelengkap portal (mis. 2026) hanya masuk selector, bukan agregasi resmi.
  extractPortalRainfallYears(sources).forEach((y) => years.add(y));

  return Array.from(years).sort((a, b) => Number(b) - Number(a));
}

/**
 * Tahun yang tersedia dari sumber pelengkap Portal HTML.
 * Tidak pernah dipakai untuk statistik resmi/IDW.
 */
export function extractPortalRainfallYears(sources = {}) {
  const portal = sources?.portalRainfall;
  if (!portal || portal.available === false) return [];

  const years = new Set();
  (portal.years ?? []).forEach((y) => {
    const year = String(y);
    if (/^\d{4}$/.test(year)) years.add(year);
  });

  return Array.from(years).sort((a, b) => Number(a) - Number(b));
}

/**
 * Ringkasan nilai portal per bulan dari seluruh indikator.
 * Bulan missing tidak dihitung sebagai nol; nol valid dihitung sebagai nilai.
 */
export function summarizePortalMonths(indicators = {}) {
  const byMonth = new Map();

  Object.values(indicators ?? {}).forEach((indicator) => {
    Object.entries(indicator?.months ?? {}).forEach(([bulan, value]) => {
      const month = Number(bulan);
      if (!(month >= 1 && month <= 12)) return;

      if (!byMonth.has(month)) {
        byMonth.set(month, { bulan: month, tersedia: 0, missing: 0, total: 0, sum: 0 });
      }
      const row = byMonth.get(month);
      row.total++;

      if (value?.is_missing) {
        row.missing++;
      } else {
        row.tersedia++;
        row.sum += Number(value?.nilai ?? 0);
      }
    });
  });

  return Array.from(byMonth.values())
    .sort((a, b) => a.bulan - b.bulan)
    .map((row) => ({
      bulan: row.bulan,
      tersedia: row.tersedia,
      missing: row.missing,
      total: row.total,
      rata_rata: row.tersedia > 0 ? Number((row.sum / row.tersedia).toFixed(2)) : null
    }));
}

export function getLatestYear(years = [], fallback = '') {
  if (!Array.isArray(years) || years.length === 0) return fallback;
  const sorted = [...years].sort((a, b) => Number(a) - Number(b));
  return String(sorted[sorted.length - 1]);
}

export function formatPeriodRange(years = [], fallback = 'Belum tersedia') {
  if (!Array.isArray(years) || years.length === 0) return fallback;
  const sorted = [...years].sort((a, b) => Number(a) - Number(b));
  const min = sorted[0];
  const max = sorted[sorted.length - 1];
  return min === max ? String(min) : `${min}–${max}`;
}

export function getIdwYear(geospatial = {}, sources = {}, fallback = '') {
  return resolveIdwDisplayYear(geospatial, sources, 'all', fallback);
}

/**
 * Daftar tahun unik yang tersedia pada estimasi area IDW.
 * Riwayat multi-tahun tetap dipertahankan; pemilihan tahun dilakukan eksplisit di konsumen.
 */
export function extractIdwYears(sources = {}) {
  const years = new Set();
  (sources?.areaRainfallEstimates ?? []).forEach((r) => {
    const y = Number(r?.tahun);
    if (Number.isInteger(y) && y >= 2000) years.add(String(y));
  });
  return Array.from(years).sort((a, b) => Number(a) - Number(b));
}

/**
 * Menentukan tahun IDW yang boleh ditampilkan:
 * - tahun terpilih hanya dipakai jika estimasi tahun itu benar-benar tersedia;
 * - jika tidak tersedia, kembalikan string kosong (empty-state), BUKAN tahun lain;
 * - tanpa filter tahun, gunakan metadata layer (tahun IDW utama dari backend), lalu tahun estimasi terbesar.
 */
export function resolveIdwDisplayYear(geospatial = {}, sources = {}, selectedYear = 'all', fallback = '') {
  const idwYears = extractIdwYears(sources);

  if (selectedYear !== undefined && selectedYear !== null && selectedYear !== 'all') {
    return idwYears.includes(String(selectedYear)) ? String(selectedYear) : '';
  }

  const metaPeriod = String(geospatial?.layers?.rainfall?.period ?? '').trim();
  if (/^\d{4}$/.test(metaPeriod)) {
    return metaPeriod;
  }

  if (idwYears.length > 0) {
    return idwYears[idwYears.length - 1];
  }

  return fallback;
}

/**
 * Mengambil estimasi IDW untuk pasangan wilayah + tahun yang eksplisit.
 * Tidak pernah mengembalikan baris tahun lain sebagai pengganti.
 */
export function findAreaEstimate(estimates = [], { tingkatWilayah = '', wilayah = '', tahun = '' } = {}) {
  const targetLevel = String(tingkatWilayah || '').toUpperCase();
  const targetRegion = normKey(wilayah);
  const targetYear = String(tahun ?? '').trim();

  if (!targetLevel || !targetRegion || !/^\d{4}$/.test(targetYear)) return null;

  return (estimates ?? []).find((r) =>
    String(r?.tingkat_wilayah || '').toUpperCase() === targetLevel
    && normKey(r?.wilayah) === targetRegion
    && String(r?.tahun) === targetYear
  ) ?? null;
}

/**
 * Menyelaraskan tahun global ke tahun lokal curah hujan.
 * Tahun yang belum memiliki data TETAP dipilih (bukan diam-diam diganti 'all'),
 * agar halaman dapat menampilkan empty-state yang menjelaskan kondisinya.
 */
export function syncRainfallYearFromGlobal(globalYear) {
  if (globalYear === undefined || globalYear === null || globalYear === 'all') return 'all';
  return String(globalYear);
}

/**
 * Menghitung state filter tahun curah hujan:
 * - `selected` tidak pernah diubah menjadi tahun lain;
 * - `isUnavailable` true bila tahun dipilih belum ada datanya;
 * - `options` tetap memuat tahun terpilih agar chip filter dapat ditampilkan.
 */
export function resolveRainfallYearState(selectedYear = 'all', availableYears = []) {
  const available = Array.from(new Set(
    (availableYears ?? [])
      .map((y) => String(y).trim())
      .filter((y) => /^\d{4}$/.test(y))
  )).sort((a, b) => Number(a) - Number(b));

  const selected = (selectedYear === undefined || selectedYear === null || selectedYear === 'all')
    ? 'all'
    : String(selectedYear);

  const isUnavailable = selected !== 'all' && !available.includes(selected);
  const options = [...available];
  if (isUnavailable) {
    options.push(selected);
    options.sort((a, b) => Number(a) - Number(b));
  }

  return { selected, available, options, isUnavailable };
}

/**
 * Peta tahun → status kelengkapan (FULL/PARTIAL/UNKNOWN) dari analytics tahunan.
 * Status yang tidak tersedia TIDAK dianggap FULL.
 */
export function getAnnualYearStatusMap(analytics = {}) {
  const map = new Map();
  (analytics?.annual ?? []).forEach((r) => {
    const y = String(r?.tahun ?? '').trim();
    if (/^\d{4}$/.test(y)) {
      map.set(y, String(r?.year_status ?? r?.yearStatus ?? 'UNKNOWN').toUpperCase());
    }
  });
  return map;
}

/**
 * Mendeteksi record yang berasal dari tahun parsial (mis. untuk tabel kelengkapan).
 * Record TAHUNAN pada tahun parsial tidak boleh dianggap otomatis lengkap.
 */
export function extractPartialYearsFromRecords(records = [], analytics = {}) {
  const statusMap = getAnnualYearStatusMap(analytics);
  const years = new Set();
  (records ?? []).forEach((r) => {
    const y = String(r?.tahun ?? '');
    if (statusMap.get(y) === 'PARTIAL') years.add(y);
  });
  return Array.from(years).sort((a, b) => Number(a) - Number(b));
}

/**
 * Jumlah stasiun valid yang benar-benar dipakai interpolasi IDW.
 * Sumber utama: metadata layer dari backend; fallback: baris estimasi area.
 */
export function getIdwStationCount(geospatial = {}, sources = {}, fallback = null) {
  const fromMeta = Number(geospatial?.layers?.rainfall?.stationCount);
  if (Number.isInteger(fromMeta) && fromMeta > 0) return fromMeta;

  const estimate = (sources?.areaRainfallEstimates ?? []).find((r) => {
    const n = Number(r?.jumlah_lokasi_stasiun);
    return Number.isInteger(n) && n > 0;
  });
  if (estimate) return Number(estimate.jumlah_lokasi_stasiun);

  const stationCount = (sources?.stations ?? []).length;
  if (stationCount > 0) return stationCount;

  return fallback;
}

/**
 * Status ketersediaan layer peta IDW: tahun/status metadata harus cocok dengan berkas yang disajikan.
 */
export function getIdwLayerAvailability(geospatial = {}) {
  const layer = geospatial?.layers?.rainfall ?? {};
  const period = String(layer?.period ?? '').trim();
  const year = /^\d{4}$/.test(period) ? period : '';
  const status = String(layer?.yearStatus ?? '').toUpperCase() === 'PARTIAL'
    ? 'PARTIAL'
    : (year ? 'FULL' : '');
  const geojsonPeriodRaw = String(layer?.geojsonPeriod ?? '').trim();
  const geojsonPeriod = /^\d{4}$/.test(geojsonPeriodRaw) ? geojsonPeriodRaw : '';
  const hasFlag = layer?.available !== undefined && layer?.available !== null;
  const available = hasFlag ? Boolean(layer.available) : Boolean(year);

  return {
    year,
    status,
    geojsonPeriod,
    available,
    reason: available
      ? ''
      : (year
        ? `Berkas peta IDW tahun ${year} tidak tersedia atau tidak cocok. Nilai tahun lain tidak ditampilkan.`
        : 'Data interpolasi IDW belum tersedia.')
  };
}

/**
 * Ringkasan cakupan wilayah untuk satu tahun data permukiman.
 * Hanya baris dengan nilai valid yang dihitung; nilai kosong tidak dianggap nol.
 */
export function summarizeSettlementYear(longRows = [], year = '', totalRegions = 0) {
  const targetYear = String(year ?? '');
  const rows = (longRows ?? []).filter((r) => String(r?.tahun ?? '') === targetYear);

  const validRows = rows.filter((r) => {
    const raw = r?.luas_permukiman_raw;
    return raw !== undefined && raw !== null && raw !== '' && Number.isFinite(Number(raw));
  });

  const validNames = Array.from(new Set(
    validRows
      .map((r) => String(r?.wilayah || r?.namobj || r?.kapanewon || '').trim())
      .filter(Boolean)
  ));

  const sumHa = Number(validRows
    .reduce((acc, r) => acc + Number(r.luas_permukiman_raw || r.luas || 0), 0)
    .toFixed(2));

  return {
    year: targetYear,
    validCount: validNames.length,
    totalCount: totalRegions || rows.length,
    validNames,
    sumHa,
    hasData: validRows.length > 0
  };
}

/**
 * Menentukan tahun target permukiman tanpa fallback tahun tebakan.
 * Tahun terpilih selalu dihormati; jika tidak ada, gunakan tahun terbaru yang tersedia.
 */
export function resolveSettlementTargetYear(selectedYear = 'all', latestYear = '') {
  const hasSelection = selectedYear !== undefined
    && selectedYear !== null
    && String(selectedYear).trim() !== ''
    && selectedYear !== 'all';
  return hasSelection ? String(selectedYear) : String(latestYear ?? '').trim();
}

/**
 * Tahun yang dipakai untuk daftar wilayah permukiman yang belum tersedia.
 * Bila tahun target tidak memiliki data, gunakan tahun terbaru yang tersedia.
 */
export function resolvePendingSettlementYear(targetYear = '', availableYears = [], latestYear = '') {
  const years = new Set(
    (availableYears ?? [])
      .map((y) => String(y).trim())
      .filter(Boolean)
  );
  const target = String(targetYear ?? '').trim();
  if (target !== '' && years.has(target)) return target;

  const latest = String(latestYear ?? '').trim();
  if (latest !== '' && years.has(latest)) return latest;

  return '';
}

/**
 * Mengambil baris permukiman untuk pasangan wilayah + tahun yang eksplisit.
 * Tidak pernah mengembalikan baris tahun lain sebagai pengganti.
 */
export function findSettlementRow(longRows = [], { tahun = '', wilayah = '' } = {}) {
  const targetYear = String(tahun ?? '').trim();
  const targetRegion = normKey(wilayah);
  if (!/^\d{4}$/.test(targetYear) || !targetRegion) return null;

  return (longRows ?? []).find((r) =>
    String(r?.tahun ?? '') === targetYear
    && normKey(r?.wilayah || r?.namobj || r?.desa || r?.kapanewon) === targetRegion
  ) ?? null;
}

export function hasValidSettlementValue(row) {
  if (!row) return false;
  const raw = row?.luas_permukiman_raw ?? row?.luas;
  return raw !== undefined && raw !== null && raw !== '' && Number.isFinite(Number(raw));
}

export function getIndicatorCount(meta = {}, sources = {}, fallback = 22) {
  const fromMeta = Number(meta?.sources?.rainfall?.indicator_count);
  if (Number.isInteger(fromMeta) && fromMeta > 0) {
    return fromMeta;
  }

  const baseIds = new Set();
  (sources?.rainfallRecords ?? []).forEach((r) => {
    const raw = String(r?.base_id_data || r?.id_data || '').trim();
    if (raw) {
      const parts = raw.split('.');
      baseIds.add(parts.length >= 3 ? parts.slice(0, 3).join('.') : raw);
    }
  });

  return baseIds.size > 0 ? baseIds.size : fallback;
}

export function getPeakAnnualRainfall(analytics = {}) {
  const rows = analytics?.annual ?? [];
  const normalized = [];

  for (const row of rows) {
    const raw = row?.rata_rata_mm;
    // NULL / kosong bukan nol: lewati sebelum konversi Number (Number(null) === 0).
    if (raw === null || raw === undefined || raw === '') continue;
    const val = Number(raw);
    if (!Number.isFinite(val)) continue;
    normalized.push({
      tahun: String(row.tahun),
      rata_rata_mm: val,
      status: String(row?.year_status ?? row?.yearStatus ?? 'UNKNOWN').toUpperCase()
    });
  }

  if (normalized.length === 0) return null;

  // Tahun parsial/tidak diketahui tidak boleh menjadi puncak selama masih ada tahun penuh.
  const fullRows = normalized.filter((r) => r.status === 'FULL');
  const pool = fullRows.length > 0 ? fullRows : normalized;

  let peak = null;
  for (const row of pool) {
    if (!peak || row.rata_rata_mm > peak.rata_rata_mm) {
      peak = row;
    }
  }

  return {
    tahun: peak.tahun,
    rata_rata_mm: peak.rata_rata_mm,
    is_partial: fullRows.length === 0
  };
}

export function computeCountySettlementSummary(longKap = [], settTrend = [], selectedYear = 'all', latestSettlementYr = '') {
  const targetYr = selectedYear !== 'all' ? String(selectedYear) : String(latestSettlementYr || '');

  if (!targetYr) {
    return {
      hasData: false,
      targetYear: '',
      sumHa: null,
      countKapanewon: 0,
      sub: 'Data belum tersedia'
    };
  }

  const validKapRows = (longKap ?? []).filter(
    (r) => String(r?.tahun) === targetYr
      && r?.luas_permukiman_raw !== undefined
      && r?.luas_permukiman_raw !== null
      && r?.luas_permukiman_raw !== ''
      && Number.isFinite(Number(r.luas_permukiman_raw))
  );

  if (validKapRows.length > 0) {
    const sumHa = Number(validKapRows.reduce((acc, r) => acc + Number(r.luas_permukiman_raw || r.luas || 0), 0).toFixed(2));
    return {
      hasData: true,
      targetYear: targetYr,
      sumHa,
      countKapanewon: validKapRows.length,
      sub: selectedYear !== 'all'
        ? `Tahun ${targetYr} (${validKapRows.length} Kapanewon terdata)`
        : `Tahun ${targetYr} (Terbaru · ${validKapRows.length} Kapanewon)`
    };
  }

  if (selectedYear !== 'all') {
    const row = (settTrend ?? []).find((r) => String(r?.tahun) === targetYr);
    if (row && Number.isFinite(Number(row.total_nilai))) {
      return {
        hasData: true,
        targetYear: targetYr,
        sumHa: Number(Number(row.total_nilai).toFixed(2)),
        countKapanewon: Number(row.jumlah_record || 17),
        sub: `Tahun ${targetYr}`
      };
    }

    return {
      hasData: false,
      targetYear: targetYr,
      sumHa: null,
      countKapanewon: 0,
      sub: `Tahun ${targetYr}`
    };
  }

  if (Array.isArray(settTrend) && settTrend.length > 0) {
    const latest = settTrend[settTrend.length - 1];
    return {
      hasData: true,
      targetYear: String(latest.tahun),
      sumHa: Number(Number(latest.total_nilai).toFixed(2)),
      countKapanewon: Number(latest.jumlah_record || 17),
      sub: `Tahun ${latest.tahun} (Terbaru)`
    };
  }

  return {
    hasData: false,
    targetYear: targetYr,
    sumHa: null,
    countKapanewon: 0,
    sub: 'Data belum tersedia'
  };
}
