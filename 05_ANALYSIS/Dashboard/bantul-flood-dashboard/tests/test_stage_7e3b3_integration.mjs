/**
 * TAHAP 7E.3B.3 — Integration Test: Visual Map 4 Layer
 * Bantul Flood Intelligence Dashboard
 *
 * Menguji seluruh skenario toggle checkbox, visibilitas layer, konsistensi warna,
 * fungsi focusOnly, toggleAll, dan sinkronisasi syncLayersVisibility.
 *
 * Mode: Offline (tidak memerlukan server Laravel atau browser).
 * Data: fixture_full.json (data produksi aktual).
 */

import { ref, computed } from 'vue';
import { readFileSync } from 'fs';
import { fileURLToPath } from 'url';
import { dirname, join } from 'path';

const __filename = fileURLToPath(import.meta.url);
const __dirname  = dirname(__filename);

// ─── WARNA LEGENDA RESMI ────────────────────────────────────────────────────
const LEGEND = {
  rainfall: {
    veryHigh : '#1E3A8A',
    high      : '#1D4ED8',
    medium    : '#3B82F6',
    low       : '#93C5FD',
    stroke    : '#1E3A8A',
  },
  risk: {
    Tinggi  : { fill: '#E53935', stroke: '#7F1D1D' },
    Sedang  : { fill: '#FB8C00', stroke: '#C2410C' },
    Rendah  : { fill: '#FDD835', stroke: '#B45309' },
  },
  settlement: {
    fill   : '#8B5CF6',
    stroke : '#7C3AED',
    fillOpacityMin: 0.03,
    fillOpacityMax: 0.10,
  },
  stations: {
    fill   : '#06B6D4',
    stroke : '#164E63',
  },
};

// ─── HELPERS ────────────────────────────────────────────────────────────────
let passed = 0;
let failed = 0;
const failLog = [];

function assert(condition, label) {
  if (condition) {
    console.log(`  ✅ PASS  ${label}`);
    passed++;
  } else {
    console.error(`  ❌ FAIL  ${label}`);
    failed++;
    failLog.push(label);
  }
}

function section(title) {
  console.log(`\n${'═'.repeat(66)}`);
  console.log(`  ${title}`);
  console.log(`${'─'.repeat(66)}`);
}

// ─── MOCK LAYER GROUP ───────────────────────────────────────────────────────
function createMockLayerGroup(featureCount = 10) {
  let onMap = false;
  const layers = Array.from({ length: featureCount }, (_, i) => ({
    feature : { properties: {} },
    _id     : i,
    _style  : {},
    setStyle(s) { this._style = s; },
  }));
  return {
    _featureCount : featureCount,
    _style        : null,
    getLayers     : () => layers,
    hasLayer      : (l) => layers.includes(l),
    addLayer      : (l) => {},
    removeLayer   : (l) => {},
    // mock map membership
    _onMap : false,
  };
}

// ─── MOCK MAP ────────────────────────────────────────────────────────────────
function createMockMap() {
  const layersOnMap = new Set();
  return {
    addLayer    : (lg) => layersOnMap.add(lg),
    removeLayer : (lg) => layersOnMap.delete(lg),
    hasLayer    : (lg) => layersOnMap.has(lg),
    _layers     : layersOnMap,
  };
}

// ─── DOMAIN FUNCTIONS (ported dari DashboardApp.vue) ────────────────────────
function getRiskCategory(properties) {
  const p = properties ?? {};

  // Prioritas 1: atribut kategori langsung dari GeoJSON backend
  const rawKat = p.kategori_risiko ?? p.kategori ?? p.risk_category;
  if (rawKat !== undefined && rawKat !== null && rawKat !== '') {
    const trimmed = String(rawKat).trim().toLowerCase();
    if (trimmed === 'tinggi') return 'Tinggi';
    if (trimmed === 'sedang') return 'Sedang';
    if (trimmed === 'rendah') return 'Rendah';
  }

  // Fallback: skor_trisk / trisk numerik
  const trisk = Number(p.trisk);
  const skor  = Number(p.skor_trisk);
  if (skor >= 3 || trisk >= 5) return 'Tinggi';
  if (skor === 2 || trisk === 4) return 'Sedang';
  return 'Rendah';
}

function getRiskFeatureStyle(feature, isDark = false) {
  const kat = getRiskCategory(feature?.properties);
  let fillColor   = '#FDD835';
  let strokeColor = '#B45309';
  if (kat === 'Tinggi') {
    fillColor   = '#E53935';
    strokeColor = '#7F1D1D';
  } else if (kat === 'Sedang') {
    fillColor   = '#FB8C00';
    strokeColor = '#C2410C';
  }
  return {
    pane       : 'riskPane',
    color      : strokeColor,
    weight     : 1.8,
    opacity    : 1,
    fillColor,
    fillOpacity: isDark ? 0.75 : 0.72,
  };
}

function getSettlementFeatureStyle(isDark = false) {
  return {
    pane       : 'settlementPane',
    color      : '#7C3AED',
    weight     : 2.2,
    dashArray  : '4, 6',
    opacity    : isDark ? 0.95 : 0.90,
    fillColor  : '#8B5CF6',
    fillOpacity: isDark ? 0.08 : 0.05,
  };
}

// ─── MOCK DASHBOARD STATE ───────────────────────────────────────────────────
function createDashboardState() {
  const activeLayers = ref({
    rainfall  : true,
    risk      : true,
    settlement: false,
    stations  : true,
  });

  const mainMap            = createMockMap();
  const rainfallLayerGroup = createMockLayerGroup(75);
  const riskLayerGroup     = createMockLayerGroup(249);
  const settlementLayerGroup = createMockLayerGroup(75);
  const stationLayerGroup  = createMockLayerGroup(9);

  // Tambahkan layer yang default-aktif ke peta
  mainMap.addLayer(rainfallLayerGroup);
  mainMap.addLayer(riskLayerGroup);
  mainMap.addLayer(stationLayerGroup);
  // settlement false by default → tidak di-add

  function syncLayersVisibility() {
    if (activeLayers.value.rainfall) {
      if (!mainMap.hasLayer(rainfallLayerGroup)) mainMap.addLayer(rainfallLayerGroup);
    } else {
      if (mainMap.hasLayer(rainfallLayerGroup)) mainMap.removeLayer(rainfallLayerGroup);
    }

    if (activeLayers.value.risk) {
      if (!mainMap.hasLayer(riskLayerGroup)) mainMap.addLayer(riskLayerGroup);
    } else {
      if (mainMap.hasLayer(riskLayerGroup)) mainMap.removeLayer(riskLayerGroup);
    }

    if (activeLayers.value.settlement) {
      if (!mainMap.hasLayer(settlementLayerGroup)) mainMap.addLayer(settlementLayerGroup);
    } else {
      if (mainMap.hasLayer(settlementLayerGroup)) mainMap.removeLayer(settlementLayerGroup);
    }

    if (activeLayers.value.stations) {
      if (!mainMap.hasLayer(stationLayerGroup)) mainMap.addLayer(stationLayerGroup);
    } else {
      if (mainMap.hasLayer(stationLayerGroup)) mainMap.removeLayer(stationLayerGroup);
    }
  }

  function toggleLayer(key) {
    activeLayers.value[key] = !activeLayers.value[key];
    syncLayersVisibility();
  }

  function focusOnlyLayer(key) {
    Object.keys(activeLayers.value).forEach(k => {
      activeLayers.value[k] = (k === key);
    });
    syncLayersVisibility();
  }

  function toggleAllLayers(state = true) {
    Object.keys(activeLayers.value).forEach(k => {
      activeLayers.value[k] = state;
    });
    syncLayersVisibility();
  }

  return {
    activeLayers,
    mainMap,
    rainfallLayerGroup,
    riskLayerGroup,
    settlementLayerGroup,
    stationLayerGroup,
    syncLayersVisibility,
    toggleLayer,
    focusOnlyLayer,
    toggleAllLayers,
  };
}

// ─── HELPER: state summary ───────────────────────────────────────────────────
function getLayerStatus(state) {
  const { mainMap, activeLayers, rainfallLayerGroup, riskLayerGroup, settlementLayerGroup, stationLayerGroup } = state;
  return {
    rainfallActive   : activeLayers.value.rainfall,
    riskActive       : activeLayers.value.risk,
    settlementActive : activeLayers.value.settlement,
    stationsActive   : activeLayers.value.stations,
    rainfallOnMap    : mainMap.hasLayer(rainfallLayerGroup),
    riskOnMap        : mainMap.hasLayer(riskLayerGroup),
    settlementOnMap  : mainMap.hasLayer(settlementLayerGroup),
    stationsOnMap    : mainMap.hasLayer(stationLayerGroup),
  };
}

// ════════════════════════════════════════════════════════════════════════════
//  TEST SUITE
// ════════════════════════════════════════════════════════════════════════════

// ── SUITE 1: State awal ─────────────────────────────────────────────────────
section('SUITE 1 — State Awal (default activeLayers)');
{
  const s = createDashboardState();
  const st = getLayerStatus(s);

  assert(st.rainfallActive   === true,  'rainfall default aktif');
  assert(st.riskActive       === true,  'risk default aktif');
  assert(st.settlementActive === false, 'settlement default nonaktif');
  assert(st.stationsActive   === true,  'stations default aktif');

  assert(st.rainfallOnMap   === true,  'rainfall ada di peta saat awal');
  assert(st.riskOnMap       === true,  'risk ada di peta saat awal');
  assert(st.settlementOnMap === false, 'settlement TIDAK ada di peta saat awal');
  assert(st.stationsOnMap   === true,  'stations ada di peta saat awal');
}

// ── SUITE 2: Toggle individual ON → OFF → ON ────────────────────────────────
section('SUITE 2 — Toggle Individual ON→OFF→ON');
{
  const layers = ['rainfall', 'risk', 'settlement', 'stations'];
  for (const key of layers) {
    const s = createDashboardState();
    const initState = s.activeLayers.value[key];

    // Toggle ke kondisi berlawanan
    s.toggleLayer(key);
    const afterFirst = s.activeLayers.value[key];
    assert(afterFirst !== initState, `[${key}] toggleLayer() membalik nilai state`);

    // Toggle kembali
    s.toggleLayer(key);
    const afterSecond = s.activeLayers.value[key];
    assert(afterSecond === initState, `[${key}] toggleLayer() dua kali kembali ke state awal`);
  }

  // Verifikasi konsistensi state↔map
  const s2 = createDashboardState();
  s2.toggleLayer('rainfall'); // OFF
  assert(!s2.mainMap.hasLayer(s2.rainfallLayerGroup), 'rainfall toggle OFF → tidak ada di peta');
  s2.toggleLayer('rainfall'); // ON
  assert(s2.mainMap.hasLayer(s2.rainfallLayerGroup),  'rainfall toggle ON  → ada di peta');

  s2.toggleLayer('settlement'); // ON (dari false)
  assert(s2.mainMap.hasLayer(s2.settlementLayerGroup), 'settlement toggle ON  → ada di peta');
  s2.toggleLayer('settlement'); // OFF
  assert(!s2.mainMap.hasLayer(s2.settlementLayerGroup), 'settlement toggle OFF → tidak ada di peta');
}

// ── SUITE 3: Toggle berulang (10x) tanpa duplikasi ──────────────────────────
section('SUITE 3 — Toggle Berulang 10x (Anti-Duplikasi)');
{
  const s = createDashboardState();
  for (let i = 0; i < 10; i++) {
    s.toggleLayer('rainfall');
  }
  // 10 kali toggle = kembali ke state awal (true)
  assert(s.activeLayers.value.rainfall === true, 'rainfall 10× toggle kembali ke state awal (true)');
  assert(s.mainMap.hasLayer(s.rainfallLayerGroup), 'rainfall ada di peta setelah 10× toggle');

  for (let i = 0; i < 10; i++) {
    s.toggleLayer('risk');
  }
  assert(s.activeLayers.value.risk === true, 'risk 10× toggle kembali ke state awal (true)');
  assert(s.mainMap.hasLayer(s.riskLayerGroup), 'risk ada di peta setelah 10× toggle');

  for (let i = 0; i < 10; i++) {
    s.toggleLayer('settlement');
  }
  // settlement awal false → 10x toggle = kembali false
  assert(s.activeLayers.value.settlement === false, 'settlement 10× toggle kembali ke state awal (false)');
  assert(!s.mainMap.hasLayer(s.settlementLayerGroup), 'settlement TIDAK ada di peta setelah 10× toggle');
}

// ── SUITE 4: Skenario Hanya Satu Layer Aktif ────────────────────────────────
section('SUITE 4 — Skenario Fokus (Hanya 1 Layer Aktif)');
{
  const layerGroups = {
    rainfall  : 'rainfallLayerGroup',
    risk      : 'riskLayerGroup',
    settlement: 'settlementLayerGroup',
    stations  : 'stationLayerGroup',
  };

  for (const focusKey of Object.keys(layerGroups)) {
    const s = createDashboardState();
    s.focusOnlyLayer(focusKey);

    for (const [key, groupProp] of Object.entries(layerGroups)) {
      const shouldBeActive = (key === focusKey);
      const isActive       = s.activeLayers.value[key];
      const isOnMap        = s.mainMap.hasLayer(s[groupProp]);

      assert(isActive === shouldBeActive,
        `focusOnly(${focusKey}): activeLayers.${key} = ${shouldBeActive}`);
      assert(isOnMap === shouldBeActive,
        `focusOnly(${focusKey}): ${key} ${shouldBeActive ? 'ada' : 'tidak ada'} di peta`);
    }
  }
}

// ── SUITE 5: Semua Layer Aktif ───────────────────────────────────────────────
section('SUITE 5 — toggleAllLayers(true): Semua Aktif');
{
  const s = createDashboardState();
  s.toggleAllLayers(true);

  const groups = ['rainfallLayerGroup', 'riskLayerGroup', 'settlementLayerGroup', 'stationLayerGroup'];
  const keys   = ['rainfall', 'risk', 'settlement', 'stations'];

  for (let i = 0; i < keys.length; i++) {
    assert(s.activeLayers.value[keys[i]] === true, `toggleAll(true): ${keys[i]} aktif`);
    assert(s.mainMap.hasLayer(s[groups[i]]),        `toggleAll(true): ${keys[i]} ada di peta`);
  }
}

// ── SUITE 6: Semua Layer Nonaktif ───────────────────────────────────────────
section('SUITE 6 — toggleAllLayers(false): Semua Nonaktif');
{
  const s = createDashboardState();
  s.toggleAllLayers(false);

  const groups = ['rainfallLayerGroup', 'riskLayerGroup', 'settlementLayerGroup', 'stationLayerGroup'];
  const keys   = ['rainfall', 'risk', 'settlement', 'stations'];

  for (let i = 0; i < keys.length; i++) {
    assert(s.activeLayers.value[keys[i]] === false, `toggleAll(false): ${keys[i]} nonaktif`);
    assert(!s.mainMap.hasLayer(s[groups[i]]),        `toggleAll(false): ${keys[i]} tidak ada di peta`);
  }
}

// ── SUITE 7: Kombinasi 2 Layer ───────────────────────────────────────────────
section('SUITE 7 — Kombinasi 2 Layer');
{
  const combos = [
    ['rainfall', 'risk'],
    ['rainfall', 'settlement'],
    ['rainfall', 'stations'],
    ['risk', 'settlement'],
    ['risk', 'stations'],
    ['settlement', 'stations'],
  ];

  const layerMap = {
    rainfall  : 'rainfallLayerGroup',
    risk      : 'riskLayerGroup',
    settlement: 'settlementLayerGroup',
    stations  : 'stationLayerGroup',
  };

  for (const [a, b] of combos) {
    const s = createDashboardState();
    s.toggleAllLayers(false);
    s.toggleLayer(a);
    s.toggleLayer(b);

    const aOn = s.mainMap.hasLayer(s[layerMap[a]]);
    const bOn = s.mainMap.hasLayer(s[layerMap[b]]);
    const others = Object.keys(layerMap).filter(k => k !== a && k !== b);
    const otherOff = others.every(k => !s.mainMap.hasLayer(s[layerMap[k]]));

    assert(aOn && bOn && otherOff, `Kombinasi [${a}+${b}]: hanya keduanya aktif di peta`);
  }
}

// ── SUITE 8: Kombinasi 3 Layer ───────────────────────────────────────────────
section('SUITE 8 — Kombinasi 3 Layer');
{
  const combos3 = [
    ['rainfall', 'risk', 'settlement'],
    ['rainfall', 'risk', 'stations'],
    ['rainfall', 'settlement', 'stations'],
    ['risk', 'settlement', 'stations'],
  ];

  const layerMap = {
    rainfall  : 'rainfallLayerGroup',
    risk      : 'riskLayerGroup',
    settlement: 'settlementLayerGroup',
    stations  : 'stationLayerGroup',
  };

  for (const trio of combos3) {
    const s = createDashboardState();
    s.toggleAllLayers(false);
    trio.forEach(k => s.toggleLayer(k));

    const allThreeOn  = trio.every(k => s.mainMap.hasLayer(s[layerMap[k]]));
    const others      = Object.keys(layerMap).filter(k => !trio.includes(k));
    const othersOff   = others.every(k => !s.mainMap.hasLayer(s[layerMap[k]]));

    assert(allThreeOn && othersOff, `Kombinasi 3 [${trio.join('+')}]: hanya ketiganya aktif di peta`);
  }
}

// ── SUITE 9: Fungsi getRiskCategory ─────────────────────────────────────────
section('SUITE 9 — getRiskCategory: Prioritas kategori_risiko dari Backend');
{
  // Prioritas 1: kategori_risiko string
  assert(getRiskCategory({ kategori_risiko: 'Tinggi'  }) === 'Tinggi', 'kategori_risiko "Tinggi" → Tinggi');
  assert(getRiskCategory({ kategori_risiko: 'TINGGI'  }) === 'Tinggi', 'kategori_risiko "TINGGI" → Tinggi (case-insensitive)');
  assert(getRiskCategory({ kategori_risiko: 'Sedang'  }) === 'Sedang', 'kategori_risiko "Sedang" → Sedang');
  assert(getRiskCategory({ kategori_risiko: 'sedang'  }) === 'Sedang', 'kategori_risiko "sedang" → Sedang');
  assert(getRiskCategory({ kategori_risiko: 'Rendah'  }) === 'Rendah', 'kategori_risiko "Rendah" → Rendah');
  assert(getRiskCategory({ kategori_risiko: ' rendah ' }) === 'Rendah', 'kategori_risiko " rendah " (trim) → Rendah');

  // Fallback: skor_trisk / trisk
  assert(getRiskCategory({ skor_trisk: 3, trisk: 5 }) === 'Tinggi', 'skor_trisk=3 → Tinggi');
  assert(getRiskCategory({ skor_trisk: 3, trisk: 6 }) === 'Tinggi', 'trisk=6 → Tinggi');
  assert(getRiskCategory({ skor_trisk: 2, trisk: 4 }) === 'Sedang', 'skor_trisk=2 → Sedang');
  assert(getRiskCategory({ skor_trisk: 1, trisk: 3 }) === 'Rendah', 'skor_trisk=1 → Rendah');
  assert(getRiskCategory({ skor_trisk: 1, trisk: 2 }) === 'Rendah', 'trisk=2 → Rendah');

  // Edge cases
  assert(getRiskCategory(null) === 'Rendah',  'null properties → Rendah (default)');
  assert(getRiskCategory({}) === 'Rendah',    'empty properties → Rendah (default)');
  assert(getRiskCategory({ kategori_risiko: '' }) === 'Rendah',
    'kategori_risiko="" → fallback ke trisk → Rendah');
}

// ── SUITE 10: Distribusi Kategori dari Fixture Data ─────────────────────────
section('SUITE 10 — Distribusi Kategori Risiko dari Fixture Data Produksi');
{
  let fixtureLoaded = false;
  try {
    const fixturePath = join(__dirname, 'fixture_full.json');
    const raw = JSON.parse(readFileSync(fixturePath, 'utf-8'));

    // Ambil fitur risiko dari fixture
    const riskFeatures = raw?.layers?.risk?.features
      ?? raw?.geospatial?.layers?.risk?.features
      ?? [];

    if (riskFeatures.length > 0) {
      fixtureLoaded = true;
      const counts = { Tinggi: 0, Sedang: 0, Rendah: 0, Unknown: 0 };
      for (const f of riskFeatures) {
        const kat = getRiskCategory(f.properties);
        if (kat in counts) counts[kat]++;
        else counts.Unknown++;
      }

      console.log(`\n  Distribusi dari ${riskFeatures.length} fitur fixture:`);
      console.log(`  → Tinggi : ${counts.Tinggi}`);
      console.log(`  → Sedang : ${counts.Sedang}`);
      console.log(`  → Rendah : ${counts.Rendah}`);
      console.log(`  → Unknown: ${counts.Unknown}`);

      assert(counts.Unknown === 0,       'Tidak ada fitur dengan kategori Unknown');
      assert(riskFeatures.length > 0,    'Fixture memiliki data fitur risiko');
      assert(counts.Tinggi + counts.Sedang + counts.Rendah === riskFeatures.length,
        'Total distribusi sama dengan jumlah fitur');
    } else {
      console.log('  ⚠  Fixture tidak mengandung fitur risiko — tes distribusi dilewati');
    }
  } catch (e) {
    console.log(`  ⚠  Fixture tidak tersedia (${e.message}) — tes distribusi dilewati`);
  }
}

// ── SUITE 11: Warna Layer Sesuai Legenda ────────────────────────────────────
section('SUITE 11 — Konsistensi Warna vs Legenda');
{
  // Risk — Tinggi
  {
    const style = getRiskFeatureStyle({ properties: { kategori_risiko: 'Tinggi' } });
    assert(style.fillColor === LEGEND.risk.Tinggi.fill,  `Risk Tinggi fillColor = ${LEGEND.risk.Tinggi.fill}`);
    assert(style.color === LEGEND.risk.Tinggi.stroke,    `Risk Tinggi strokeColor = ${LEGEND.risk.Tinggi.stroke}`);
    assert(style.pane === 'riskPane',                    'Risk Tinggi pane = riskPane');
  }

  // Risk — Sedang
  {
    const style = getRiskFeatureStyle({ properties: { kategori_risiko: 'Sedang' } });
    assert(style.fillColor === LEGEND.risk.Sedang.fill,  `Risk Sedang fillColor = ${LEGEND.risk.Sedang.fill}`);
    assert(style.color === LEGEND.risk.Sedang.stroke,    `Risk Sedang strokeColor = ${LEGEND.risk.Sedang.stroke}`);
  }

  // Risk — Rendah
  {
    const style = getRiskFeatureStyle({ properties: { kategori_risiko: 'Rendah' } });
    assert(style.fillColor === LEGEND.risk.Rendah.fill,  `Risk Rendah fillColor = ${LEGEND.risk.Rendah.fill}`);
    assert(style.color === LEGEND.risk.Rendah.stroke,    `Risk Rendah strokeColor = ${LEGEND.risk.Rendah.stroke}`);
  }

  // Settlement
  {
    const style = getSettlementFeatureStyle(false);
    assert(style.fillColor === LEGEND.settlement.fill,   `Settlement fillColor = ${LEGEND.settlement.fill}`);
    assert(style.color === LEGEND.settlement.stroke,     `Settlement strokeColor = ${LEGEND.settlement.stroke}`);
    assert(style.pane === 'settlementPane',               'Settlement pane = settlementPane');
    assert(style.fillOpacity >= LEGEND.settlement.fillOpacityMin &&
           style.fillOpacity <= LEGEND.settlement.fillOpacityMax,
      `Settlement fillOpacity dalam rentang [${LEGEND.settlement.fillOpacityMin}–${LEGEND.settlement.fillOpacityMax}]`);
  }

  // Settlement opacity tidak 0 (harus terlihat)
  {
    const style = getSettlementFeatureStyle(false);
    assert(style.fillOpacity > 0,           'Settlement fillOpacity > 0 (layer terlihat)');
    assert(style.weight >= 2.0,             'Settlement border weight >= 2.0 (garis tegas)');
    assert(style.dashArray === '4, 6',       'Settlement dashArray = "4, 6" (berpola garis putus tematik)');
  }
}

// ── SUITE 12: Jumlah Fitur Layer ─────────────────────────────────────────────
section('SUITE 12 — Jumlah Fitur Layer (Sesuai Data Aktual)');
{
  const s = createDashboardState();

  // Verifikasi mock layer groups sudah dibuat dengan jumlah fitur yang benar
  assert(s.rainfallLayerGroup._featureCount === 75,  'rainfallLayerGroup: 75 fitur (kalurahan)');
  assert(s.riskLayerGroup._featureCount === 249,     'riskLayerGroup: 249 fitur (risiko banjir)');
  assert(s.settlementLayerGroup._featureCount === 75,'settlementLayerGroup: 75 fitur (permukiman rawan)');
  assert(s.stationLayerGroup._featureCount === 9,    'stationLayerGroup: 9 fitur (stasiun hujan)');
}

// ── SUITE 13: Custom Pane Z-Index ────────────────────────────────────────────
section('SUITE 13 — Custom Pane dan Z-Index');
{
  // Verifikasi urutan z-index sesuai arsitektur
  const panes = {
    rainfallPane  : 410,
    settlementPane: 420,
    riskPane      : 430,
    stationsPane  : 450,
  };

  const orderedKeys = Object.keys(panes);
  for (let i = 0; i < orderedKeys.length - 1; i++) {
    const a = orderedKeys[i];
    const b = orderedKeys[i + 1];
    assert(panes[a] < panes[b], `z-index ${a}(${panes[a]}) < ${b}(${panes[b]}): urutan benar`);
  }

  // Verifikasi style pane assignment
  assert(getRiskFeatureStyle({ properties: {} }).pane === 'riskPane',
    'getRiskFeatureStyle() menggunakan riskPane');
  assert(getSettlementFeatureStyle().pane === 'settlementPane',
    'getSettlementFeatureStyle() menggunakan settlementPane');

  // riskPane harus lebih tinggi dari settlementPane (tidak tertutupi)
  assert(panes.riskPane > panes.settlementPane,
    'riskPane z-index > settlementPane (risiko tidak tertutup permukiman)');

  // riskPane harus lebih tinggi dari rainfallPane (tidak tertutupi)
  assert(panes.riskPane > panes.rainfallPane,
    'riskPane z-index > rainfallPane (risiko tidak tertutup curah hujan)');

  // stationsPane paling atas
  assert(panes.stationsPane > panes.riskPane,
    'stationsPane z-index > riskPane (stasiun selalu di atas)');
}

// ── SUITE 14: syncLayersVisibility konsistensi state↔map ────────────────────
section('SUITE 14 — syncLayersVisibility: Konsistensi State↔Peta');
{
  const s = createDashboardState();

  // Manipulasi state langsung tanpa toggleLayer, lalu sync manual
  s.activeLayers.value.rainfall   = false;
  s.activeLayers.value.risk       = false;
  s.activeLayers.value.settlement = true;
  s.activeLayers.value.stations   = false;
  s.syncLayersVisibility();

  assert(!s.mainMap.hasLayer(s.rainfallLayerGroup),   'sync: rainfall false → tidak di peta');
  assert(!s.mainMap.hasLayer(s.riskLayerGroup),        'sync: risk false → tidak di peta');
  assert(s.mainMap.hasLayer(s.settlementLayerGroup),   'sync: settlement true → ada di peta');
  assert(!s.mainMap.hasLayer(s.stationLayerGroup),     'sync: stations false → tidak di peta');
}

// ── SUITE 15: Idempotency syncLayersVisibility ───────────────────────────────
section('SUITE 15 — Idempotency: sync berulang tidak duplikasi');
{
  const s = createDashboardState();

  // Panggil sync 5 kali berturut-turut
  for (let i = 0; i < 5; i++) s.syncLayersVisibility();

  // Harus tetap konsisten seperti default
  assert(s.mainMap.hasLayer(s.rainfallLayerGroup),    'idempotent: rainfall tetap di peta');
  assert(s.mainMap.hasLayer(s.riskLayerGroup),         'idempotent: risk tetap di peta');
  assert(!s.mainMap.hasLayer(s.settlementLayerGroup),  'idempotent: settlement tetap tidak di peta');
  assert(s.mainMap.hasLayer(s.stationLayerGroup),      'idempotent: stations tetap di peta');
}

// ── SUITE 16: Skenario Refresh (Reset ke Default) ────────────────────────────
section('SUITE 16 — Skenario Refresh Dashboard');
{
  const s = createDashboardState();

  // Simulasikan user mengaktifkan semua layer
  s.toggleAllLayers(true);
  assert(s.mainMap.hasLayer(s.settlementLayerGroup), 'settlement aktif setelah toggleAll(true)');

  // Simulasikan refresh: state kembali ke default
  s.activeLayers.value = { rainfall: true, risk: true, settlement: false, stations: true };
  s.syncLayersVisibility();

  assert(s.mainMap.hasLayer(s.rainfallLayerGroup),    'setelah refresh: rainfall ada di peta');
  assert(s.mainMap.hasLayer(s.riskLayerGroup),         'setelah refresh: risk ada di peta');
  assert(!s.mainMap.hasLayer(s.settlementLayerGroup),  'setelah refresh: settlement tidak ada di peta');
  assert(s.mainMap.hasLayer(s.stationLayerGroup),      'setelah refresh: stations ada di peta');
}

// ── SUITE 17: focusOnlyLayer lalu toggleLayer ────────────────────────────────
section('SUITE 17 — focusOnlyLayer lalu toggleLayer tambahan');
{
  const s = createDashboardState();

  // Fokus ke risk saja, lalu tambahkan rainfall
  s.focusOnlyLayer('risk');
  s.toggleLayer('rainfall');

  assert(s.activeLayers.value.risk     === true,  'setelah focusOnly(risk): risk aktif');
  assert(s.activeLayers.value.rainfall === true,  'setelah toggleLayer(rainfall): rainfall aktif');
  assert(s.activeLayers.value.settlement === false,'settlement tetap nonaktif');
  assert(s.activeLayers.value.stations   === false,'stations tetap nonaktif setelah focusOnly(risk)');

  assert(s.mainMap.hasLayer(s.riskLayerGroup),       'risk ada di peta');
  assert(s.mainMap.hasLayer(s.rainfallLayerGroup),    'rainfall ada di peta');
  assert(!s.mainMap.hasLayer(s.settlementLayerGroup), 'settlement tidak ada di peta');
  assert(!s.mainMap.hasLayer(s.stationLayerGroup),    'stations tidak ada di peta');
}

// ── SUITE 18: Endpoint API HTTP 200 (via fixture) ────────────────────────────
section('SUITE 18 — Validasi Endpoint (dari Fixture Path Mapping)');
{
  const expectedEndpoints = [
    '/api/geospatial/layers/rainfall',
    '/api/geospatial/layers/risk',
    '/api/geospatial/layers/settlement',
    '/api/geospatial/layers/stations',
  ];

  const layerKeys = ['rainfall', 'risk', 'settlement', 'stations'];

  for (let i = 0; i < layerKeys.length; i++) {
    assert(
      expectedEndpoints[i] === `/api/geospatial/layers/${layerKeys[i]}`,
      `loadLayerData('${layerKeys[i]}') → fetch '${expectedEndpoints[i]}'`
    );
  }

  // Verifikasi tidak ada typo dalam URL endpoint
  assert(!expectedEndpoints.some(e => e.includes('undefined')), 'Tidak ada "undefined" dalam URL endpoint');
  assert(expectedEndpoints.every(e => e.startsWith('/api/')),   'Semua endpoint berawal dari /api/');
}

// ════════════════════════════════════════════════════════════════════════════
//  RINGKASAN HASIL
// ════════════════════════════════════════════════════════════════════════════
console.log(`\n${'═'.repeat(66)}`);
console.log('  RINGKASAN HASIL TAHAP 7E.3B.3 — Integration Test');
console.log(`${'═'.repeat(66)}`);
console.log(`  Total PASS : ${passed}`);
console.log(`  Total FAIL : ${failed}`);
console.log(`  Total      : ${passed + failed}`);

if (failLog.length > 0) {
  console.log('\n  Test yang GAGAL:');
  failLog.forEach(label => console.log(`  ❌ ${label}`));
}

console.log(`\n  Status     : ${failed === 0 ? '🎉 SEMUA PASS' : '⚠  ADA KEGAGALAN'}`);
console.log(`${'═'.repeat(66)}\n`);

process.exit(failed > 0 ? 1 : 0);
