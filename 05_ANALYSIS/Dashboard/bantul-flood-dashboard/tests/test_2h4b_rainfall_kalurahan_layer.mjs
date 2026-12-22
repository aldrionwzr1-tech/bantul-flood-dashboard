/**
 * test_2h4b_rainfall_kalurahan_layer.mjs
 * Regresi integrasi layer curah hujan per Kalurahan (multi-tahun, tanpa filter tahun):
 * status OBSERVED/KAPANEWON_CONTEXT/NO_DATA, 75 poligon, urutan layer, abort, cleanup.
 */

import assert from 'node:assert';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Layer Curah Hujan per Kalurahan (4B/4G)');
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

const home = read('../resources/js/pages/HomeView.vue');
const mapLayers = read('../resources/js/composables/useMapLayers.js');
const api = read('../resources/js/services/dashboardApi.js');
const catalog = read('../resources/js/utils/dataSourceCatalog.js');
const layerMetadata = read('../resources/js/utils/layerSourceMetadata.js');

// ── Data backend aktual (read-only SELECT via service resmi) ────────────────
const phpCode = `
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
$svc = app(App\\Services\\RainfallKalurahanService::class);
$fc = $svc->buildMultiYearFeatureCollection();
$pick = function ($name) use ($fc) {
    foreach ($fc['features'] as $f) {
        if ($f['properties']['nama_kalurahan'] === $name) return $f['properties'];
    }
    return null;
};
$context = [];
foreach ($fc['features'] as $f) {
    $p = $f['properties'];
    if ($p['status'] === 'KAPANEWON_CONTEXT') $context[$p['nama_kapanewon']][] = $p['curah_hujan_mm'];
}
echo json_encode([
    'features' => count($fc['features']),
    'meta' => $fc['meta'],
    'terong' => $pick('Terong'),
    'argodadi' => $pick('Argodadi'),
    'imogiri' => $pick('Imogiri'),
    'kasihan_context' => $context['Kasihan'] ?? [],
    'bambanglipuro_context' => $context['Bambanglipuro'] ?? [],
]);
`;
const actual = JSON.parse(execFileSync('php', ['-r', phpCode.replace(/\r?\n/g, ' ')], {
  cwd: process.cwd(),
  encoding: 'utf8',
  maxBuffer: 50 * 1024 * 1024
}));

it('key layer hujan_kalurahan terdaftar di state, katalog, dan metadata sumber', () => {
  assert.ok(mapLayers.includes('hujan_kalurahan'));
  assert.ok(catalog.includes('hujan_kalurahan'));
  assert.ok(layerMetadata.includes('hujan_kalurahan'));
});

it('layer curah hujan nonaktif secara default dan layer lama tetap ada', () => {
  assert.ok(/hujan_kalurahan:\s*false/.test(mapLayers), 'Default harus nonaktif.');
  assert.ok(/risk:\s*true/.test(mapLayers));
  assert.ok(/settlement:\s*false/.test(mapLayers));
  assert.ok(/stations:\s*true/.test(mapLayers));
});

it('backend mengembalikan 75 poligon dengan status multi-tahun', () => {
  assert.strictEqual(actual.features, 75);
  assert.strictEqual(actual.meta.kalurahan_total, 75);
  assert.strictEqual(actual.meta.kalurahan_observed, 8);
  assert.strictEqual(actual.meta.kalurahan_kapanewon_context, 59);
  assert.strictEqual(actual.meta.kalurahan_no_data, 8);
});

it('OBSERVED memakai observasi langsung; Argodadi hanya tahun 2021–2024', () => {
  assert.strictEqual(actual.terong.status, 'OBSERVED');
  assert.ok(Math.abs(actual.terong.curah_hujan_mm - 2454.78) < 0.01);
  assert.strictEqual(actual.terong.jumlah_tahun_valid, 5);

  assert.strictEqual(actual.argodadi.status, 'OBSERVED');
  assert.ok(Math.abs(actual.argodadi.curah_hujan_mm - 1835.28) < 0.01);
  assert.strictEqual(actual.argodadi.periode, '2021–2024');
  assert.strictEqual(actual.argodadi.jumlah_tahun_valid, 4);
  assert.ok(! actual.argodadi.tahun_tersedia.includes(2025));
});

it('KAPANEWON_CONTEXT seragam dalam Kapanewon dan berbeda dari observasi langsung', () => {
  assert.strictEqual(actual.bambanglipuro_context.length, 3);
  assert.strictEqual(new Set(actual.bambanglipuro_context).size, 1);

  assert.strictEqual(actual.kasihan_context.length, 3);
  assert.strictEqual(new Set(actual.kasihan_context).size, 1);
  assert.ok(Math.abs(actual.kasihan_context[0] - 2252.22) < 0.01);
});

it('Kapanewon tanpa observasi menghasilkan NO_DATA dengan nilai null', () => {
  assert.strictEqual(actual.imogiri.status, 'NO_DATA');
  assert.strictEqual(actual.imogiri.curah_hujan_mm, null);
  assert.deepStrictEqual(actual.imogiri.stasiun, []);
});

it('tidak ada filter tahun pada layer peta', () => {
  assert.ok(! home.includes('rainfallKalurahanYear'));
  assert.ok(! home.includes('RAINFALL_KALURAHAN_YEARS'));
  assert.ok(! home.includes('onRainfallKalurahanYearChange'));
  assert.ok(! home.includes('layer-year-'));
  assert.ok(! api.includes('?tahun='));
  assert.ok(! /fetchRainfallKalurahan\(\s*tahun/.test(api));
});

it('cache API tunggal dan respons abort tidak disimpan', () => {
  assert.ok(api.includes('let rainfallKalurahanCache = null;'));
  assert.ok(api.includes('let inFlightRainfallKalurahan = null;'));
  assert.ok(api.includes('if (!signal?.aborted)'));
});

it('popup membedakan OBSERVED dan KAPANEWON_CONTEXT', () => {
  assert.ok(home.includes("properties.status === 'OBSERVED'"));
  assert.ok(home.includes("properties.status === 'KAPANEWON_CONTEXT'"));
  assert.ok(home.includes('Observasi langsung dari stasiun di dalam poligon Kalurahan.'));
  assert.ok(home.includes('Nilai konteks Kapanewon induk berdasarkan rata-rata observasi stasiun yang tersedia.'));
  assert.ok(home.includes('Nilai ini bukan pengukuran langsung Kalurahan.'));
  assert.ok(home.includes("'Tidak tersedia'"));
  assert.ok(! /curah_hujan_mm\s*\|\|\s*0/.test(home));
});

it('legenda membedakan nilai, observasi langsung, konteks Kapanewon, dan NO_DATA', () => {
  assert.ok(home.includes('Curah Hujan per Kalurahan (mm/tahun)'));
  assert.ok(home.includes('legend-line--observed'));
  assert.ok(home.includes('legend-line--context'));
  assert.ok(home.includes('Konteks Kapanewon'));
  assert.ok(home.includes('Tidak ada data'));
  assert.ok(home.includes('<div v-if="effectiveLayers.hujan_kalurahan" class="legend-group">'));
});

it('style membedakan OBSERVED (solid), KAPANEWON_CONTEXT (dashed), NO_DATA (abu-abu)', () => {
  assert.ok(home.includes("dashArray: isObserved ? null : (hasValue ? '5 3' : '3 3')"));
  assert.ok(home.includes("RAINFALL_NO_DATA_COLOR = '#CBD5E1'"));
  assert.ok(home.includes('rainfallKalurahanColor(properties.curah_hujan_mm)'));
});

it('titik stasiun tetap berada di atas poligon curah hujan', () => {
  assert.ok(home.includes("mainMap.createPane('hujanPane')"));
  assert.ok(home.includes("hujanPane.style.zIndex = '390'"));
  assert.ok(home.includes("pane: 'hujanPane'"));

  const paneZ = Number(home.match(/hujanPane\.style\.zIndex = '(\d+)'/)?.[1]);
  assert.ok(paneZ < 400, 'Pane hujan harus di bawah overlayPane Leaflet (400).');
});

it('LayerGroup dibersihkan saat peta dihancurkan', () => {
  const destroy = home.slice(home.indexOf('function destroyMainMap'), home.indexOf('async function renderMap'));
  assert.ok(destroy.includes('rainfallKalurahanAbort?.abort()'));
  assert.ok(destroy.includes('rainfallKalurahanLayerGroup.remove()'));
  assert.ok(destroy.includes('rainfallKalurahanLayerGroup = null'));
});

it('toggle layer lama tetap berfungsi', () => {
  assert.ok(home.includes('function toggleLayer(key)'));
  assert.ok(home.includes('mapToggleLayer(key)'));
  assert.ok(home.includes('function focusOnlyLayer(key)'));
  assert.ok(home.includes('mapFocusOnlyLayer(key)'));
  assert.ok(home.includes('function toggleAllLayers(state = true)'));

  const sync = home.slice(home.indexOf('function syncLayersVisibility'), home.indexOf('// LAYER CURAH HUJAN'));
  for (const key of ['risk', 'settlement', 'stations']) {
    assert.ok(sync.includes(`${key}:`), `Sinkronisasi ${key} hilang.`);
  }
});

it('tidak ada dependensi IDW yang dipulihkan', () => {
  const combined = [home, mapLayers, api].join('\n');
  for (const token of ['FactCurahHujanInterpolasi', 'fact_curah_hujan_interpolasi', 'legacy_idw_area_estimates', 'getIdw', 'resolveIdwDisplayYear']) {
    assert.ok(! combined.includes(token), `Dependensi IDW ditemukan: ${token}`);
  }
  assert.ok(! combined.includes('geospatial/layers/rainfall'), 'Endpoint IDW lama tidak boleh dipanggil.');
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN LAYER CURAH HUJAN KALURAHAN: ${passed} PASS, ${failed} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failed > 0) {
  process.exit(1);
}
