import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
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
import { useDashboardData } from '../resources/js/composables/useDashboardData.js';
import { useMapLayers } from '../resources/js/composables/useMapLayers.js';

const scratchContractPath = 'C:/Users/M S I/.gemini/antigravity/brain/f34102ce-a6b8-43fe-985e-d39675a79758/scratch/live_api_contract_4c.json';
assert.ok(fs.existsSync(scratchContractPath), 'Live API contract fixture harus tersedia.');

const contract = JSON.parse(fs.readFileSync(scratchContractPath, 'utf8'));
const livePayload = contract.dashboard_payload;

// ── A. Audit kontrak API aktual ───────────────────────────────────────────────
assert.equal(contract.dashboard_status, 200);
assert.ok(livePayload.meta?.sources?.rainfall);
assert.ok(Array.isArray(livePayload.analytics?.annual));
assert.ok(Array.isArray(livePayload.analytics?.settlement));
assert.ok(Array.isArray(livePayload.sources?.areaRainfallEstimates));
assert.ok(Array.isArray(livePayload.sources?.settlementKalurahanLong));
assert.ok(Array.isArray(livePayload.sources?.settlementKapanewonLong));
assert.ok(livePayload.geospatial?.layers?.rainfall);
assert.ok(livePayload.geospatial?.layers?.settlement);
assert.ok(livePayload.geospatial?.layers?.risk);
assert.ok(livePayload.geospatial?.layers?.stations);

for (const [layerKey, expectedCount] of [['rainfall', 75], ['settlement', 75], ['risk', 249], ['stations', 9]]) {
  assert.equal(contract.layers_endpoints[layerKey].status, 200);
  assert.equal(contract.layers_endpoints[layerKey].type, 'FeatureCollection');
  assert.equal(contract.layers_endpoints[layerKey].feature_count, expectedCount);
}

// ── B. Pengujian 7 helper periodMetadata.js pada payload aktual ───────────────
const liveRainYears = extractRainfallYears(livePayload.sources, livePayload.analytics);
const liveSettleYears = extractSettlementYears(livePayload.sources, livePayload.analytics, livePayload.geospatial);
const liveAllYears = extractAllAvailableYears(livePayload.sources, livePayload.analytics, livePayload.geospatial);

assert.deepEqual(liveRainYears, ['2021', '2022', '2023', '2024', '2025']);
assert.ok(liveSettleYears.includes('2024'));
assert.equal(liveAllYears[0], '2025');
assert.equal(formatPeriodRange(liveRainYears), '2021–2025');
assert.equal(getIdwYear(livePayload.geospatial, livePayload.sources), '2025');
assert.equal(getIndicatorCount(livePayload.meta, livePayload.sources), 22);
assert.equal(getPeakAnnualRainfall(livePayload.analytics)?.tahun, '2022');

// ── B2. Variasi fixture tahun 2026 & nilai nol valid vs null ──────────────────
const payload2026 = structuredClone(livePayload);
payload2026.analytics.annual.push({ tahun: '2026', rata_rata_mm: '3350.00' });
payload2026.sources.rainfallRecords.push({ tahun: 2026, curah_hujan_mm: 0, status_data: 'tetap', id_data: '1.03.0008.001' });
payload2026.sources.rainfallRecords.push({ tahun: 2027, curah_hujan_mm: null, status_data: 'tidakada', id_data: '1.03.0008.002' });
payload2026.sources.settlementKapanewonLong.push({ tahun: 2026, luas_permukiman_raw: '0', wilayah: 'Sedayu' });
payload2026.geospatial.layers.rainfall.period = '2026';
payload2026.geospatial.layers.rainfall.typeName = 'derived:idw_curah_hujan_tahunan_2026';
payload2026.geospatial.layers.settlement.period = 'Historis 2016–2026 (Terbaru 2026)';
payload2026.meta.sources.rainfall.indicator_count = 23;

const rainYears26 = extractRainfallYears(payload2026.sources, payload2026.analytics);
const settleYears26 = extractSettlementYears(payload2026.sources, payload2026.analytics, payload2026.geospatial);
const allYears26 = extractAllAvailableYears(payload2026.sources, payload2026.analytics, payload2026.geospatial);

assert.equal(getLatestYear(rainYears26), '2026');
assert.ok(!rainYears26.includes('2027'), 'Tahun dengan nilai NULL saja tidak boleh dianggap tahun valid.');
assert.ok(settleYears26.includes('2026'), 'Nilai 0 valid harus mempertahankan tahun 2026 sebagai tahun valid.');
assert.equal(allYears26[0], '2026');
assert.ok(allYears26.includes('2021'), 'Tahun historis tetap tersedia.');
assert.equal(formatPeriodRange(rainYears26), '2021–2026');
assert.equal(getIdwYear(payload2026.geospatial, payload2026.sources), '2026');
assert.equal(getIndicatorCount(payload2026.meta, payload2026.sources), 23);
assert.equal(getPeakAnnualRainfall(payload2026.analytics)?.tahun, '2026');

// Null / empty safety
assert.deepEqual(extractRainfallYears(null, null), []);
assert.deepEqual(extractSettlementYears(undefined, undefined, undefined), []);
assert.equal(formatPeriodRange([]), 'Belum tersedia');
assert.equal(getPeakAnnualRainfall({ annual: [] }), null);

// ── C. Integrasi composable & komponen Vue ─────────────────────────────────────
const { sources, analytics, geospatial, meta } = useDashboardData();
sources.value = payload2026.sources;
analytics.value = payload2026.analytics;
geospatial.value = payload2026.geospatial;
meta.value = payload2026.meta;

const { layerMetadataList } = useMapLayers();
const rainLayerMeta = layerMetadataList.value.find((l) => l.key === 'rainfall');
const settleLayerMeta = layerMetadataList.value.find((l) => l.key === 'settlement');
assert.equal(rainLayerMeta.period, '2026');
assert.equal(rainLayerMeta.typeName, 'derived:idw_curah_hujan_tahunan_2026');
assert.equal(settleLayerMeta.period, 'Historis 2016–2026 (Terbaru 2026)');

// Verifikasi integrasi periodMetadata.js pada seluruh komponen utama
const rootDir = process.cwd();
for (const relPath of [
  'resources/js/components/DashboardApp.vue',
  'resources/js/pages/HomeView.vue',
  'resources/js/pages/RainfallView.vue',
  'resources/js/pages/ExecutiveSummaryView.vue',
  'resources/js/pages/AnalyticsView.vue',
  'resources/js/composables/useMapLayers.js'
]) {
  const src = fs.readFileSync(path.join(rootDir, relPath), 'utf8');
  assert.ok(src.includes('periodMetadata.js'), `${relPath} harus menggunakan periodMetadata.js.`);
}

// ── D. Regresi statis deklarasi meta & geospatial di seluruh file .vue ───────
function collectVueFiles(dir) {
  const results = [];
  for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) {
      results.push(...collectVueFiles(full));
    } else if (entry.isFile() && entry.name.endsWith('.vue')) {
      results.push(full);
    }
  }
  return results;
}

function findUndeclaredReactiveRefs(scriptContent, fileLabel) {
  const missing = [];
  for (const varName of ['meta', 'geospatial']) {
    const usageRegex = new RegExp(`\\b${varName}\\.value\\b`);
    if (!usageRegex.test(scriptContent)) {
      continue;
    }

    const destructuredRegex = new RegExp(`\\{[^}]*\\b${varName}\\b[^}]*\\}\\s*=\\s*useDashboardData\\(`);
    const localDeclRegex = new RegExp(`\\b(?:const|let|var|function)\\s+${varName}\\b`);
    const propDeclRegex = new RegExp(`defineProps[\\s\\S]*?\\b${varName}\\s*:`);

    const isDeclared =
      destructuredRegex.test(scriptContent) ||
      localDeclRegex.test(scriptContent) ||
      propDeclRegex.test(scriptContent);

    if (!isDeclared) {
      missing.push(`${fileLabel}: menggunakan ${varName}.value tanpa deklarasi yang sah.`);
    }
  }
  return missing;
}

// Uji self-check detektor (negatif & positif tanpa false positive)
assert.equal(
  findUndeclaredReactiveRefs('const { sources } = useDashboardData(); const x = meta.value;', 'FakeFail.vue').length,
  1,
  'Harus mendeteksi meta.value tanpa deklarasi.'
);
assert.equal(
  findUndeclaredReactiveRefs('const meta = ref({}); const x = meta.value;', 'FakeLocal.vue').length,
  0,
  'Tidak boleh false positive untuk deklarasi lokal const meta.'
);

const vueFiles = collectVueFiles(path.join(rootDir, 'resources/js'));
assert.ok(vueFiles.length > 0, 'Harus menemukan file .vue di resources/js.');

const allMissing = [];
for (const vuePath of vueFiles) {
  const content = fs.readFileSync(vuePath, 'utf8');
  const scriptMatch = /<script\b[^>]*>([\s\S]*?)<\/script>/i.exec(content);
  if (!scriptMatch) continue;
  const rel = path.relative(rootDir, vuePath);
  allMissing.push(...findUndeclaredReactiveRefs(scriptMatch[1], rel));
}

assert.deepEqual(allMissing, [], `Ditemukan variabel belum dideklarasikan:\n${allMissing.join('\n')}`);

console.log('✓ Stage 4C API-to-frontend contract & component integration tests passed.');
