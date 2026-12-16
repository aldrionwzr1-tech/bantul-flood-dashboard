import assert from 'node:assert/strict';
import {
  extractRainfallYears,
  extractSettlementYears,
  extractAllAvailableYears,
  getLatestYear,
  formatPeriodRange,
  getIdwYear,
  getIndicatorCount,
  getPeakAnnualRainfall
} from '../resources/js/utils/periodMetadata.js';

// 1. Skenario data 2021–2025 & permukiman 2020–2024
const payload2025 = {
  sources: {
    rainfallRecords: [
      { tahun: 2021, curah_hujan_mm: 2100, id_data: '1.03.0008.13' },
      { tahun: 2022, curah_hujan_mm: 3098.28, id_data: '1.03.0008.13' },
      { tahun: 2025, curah_hujan_mm: 2448.97, id_data: '9.29.0002.13' }
    ],
    settlementKapanewonLong: [
      { tahun: 2020, luas_permukiman_raw: '994.11' },
      { tahun: 2023, luas_permukiman_raw: '900.00' },
      { tahun: 2024, luas_permukiman_raw: '956.57' }
    ],
    areaRainfallEstimates: [{ tahun: 2025, curah_hujan_estimasi_mm: 2400 }]
  },
  analytics: {
    annual: [
      { tahun: '2021', rata_rata_mm: '2100.00' },
      { tahun: '2022', rata_rata_mm: '3098.28' },
      { tahun: '2025', rata_rata_mm: '2448.97' }
    ],
    settlement: [
      { tahun: '2020', total_nilai: '994.11' },
      { tahun: '2023', total_nilai: '900.00' }
    ]
  },
  geospatial: {
    layers: {
      rainfall: { period: '2025', typeName: 'derived:idw_curah_hujan_tahunan_2025' }
    }
  },
  meta: {
    sources: {
      rainfall: { indicator_count: 22 }
    }
  }
};

const rainYears2025 = extractRainfallYears(payload2025.sources, payload2025.analytics);
assert.deepEqual(rainYears2025, ['2021', '2022', '2025']);
assert.equal(formatPeriodRange(rainYears2025), '2021–2025');
assert.equal(getLatestYear(rainYears2025), '2025');
assert.equal(getIdwYear(payload2025.geospatial, payload2025.sources), '2025');
assert.equal(getIndicatorCount(payload2025.meta, payload2025.sources), 22);
assert.equal(getPeakAnnualRainfall(payload2025.analytics).tahun, '2022');

// 2. Skenario munculnya tahun 2026 tanpa ubah kode frontend (data historis tetap ada)
const payload2026 = {
  sources: {
    rainfallRecords: [
      ...payload2025.sources.rainfallRecords,
      { tahun: 2026, curah_hujan_mm: 3250.5, id_data: '1.03.0008.13' }
    ],
    settlementKapanewonLong: [
      ...payload2025.sources.settlementKapanewonLong,
      { tahun: 2026, luas_permukiman_raw: '980.00' }
    ],
    areaRainfallEstimates: [{ tahun: 2026, curah_hujan_estimasi_mm: 3200 }]
  },
  analytics: {
    annual: [
      ...payload2025.analytics.annual,
      { tahun: '2026', rata_rata_mm: '3250.50' }
    ],
    settlement: [
      ...payload2025.analytics.settlement,
      { tahun: '2026', total_nilai: '980.00' }
    ]
  },
  geospatial: {
    layers: {
      rainfall: { period: '2026', typeName: 'derived:idw_curah_hujan_tahunan_2026' }
    }
  },
  meta: {
    sources: {
      rainfall: { indicator_count: 24 }
    }
  }
};

const rainYears2026 = extractRainfallYears(payload2026.sources, payload2026.analytics);
const allYears2026 = extractAllAvailableYears(payload2026.sources, payload2026.analytics, payload2026.geospatial);
const settleYears2026 = extractSettlementYears(payload2026.sources, payload2026.analytics, payload2026.geospatial);

assert.equal(getLatestYear(rainYears2026), '2026');
assert.equal(formatPeriodRange(rainYears2026), '2021–2026');
assert.equal(allYears2026[0], '2026');
assert.ok(allYears2026.includes('2021'), 'Tahun historis tetap dapat dipilih.');
assert.ok(settleYears2026.includes('2026'));
assert.equal(getIdwYear(payload2026.geospatial, payload2026.sources), '2026');
assert.equal(getIndicatorCount(payload2026.meta, payload2026.sources), 24);
assert.equal(getPeakAnnualRainfall(payload2026.analytics).tahun, '2026');

// 3. Skenario respons kosong, null, dan kegagalan API ditangani aman
assert.deepEqual(extractRainfallYears(null, undefined), []);
assert.deepEqual(extractSettlementYears({}, null, undefined), []);
assert.deepEqual(extractAllAvailableYears(undefined, undefined, undefined), []);
assert.equal(getLatestYear([], ''), '');
assert.equal(formatPeriodRange([]), 'Belum tersedia');
assert.equal(getIdwYear(null, null, ''), '');
assert.equal(getPeakAnnualRainfall(null), null);

console.log('✓ Stage 3D dynamic frontend metadata tests passed (all assertions).');
