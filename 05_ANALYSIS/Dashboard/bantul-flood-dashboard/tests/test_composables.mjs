import assert from 'node:assert';
import { useTheme } from '../resources/js/composables/useTheme.js';
import { useChartManager } from '../resources/js/composables/useChartManager.js';
import { useDashboardData } from '../resources/js/composables/useDashboardData.js';
import { useDashboardFilters } from '../resources/js/composables/useDashboardFilters.js';
import { useMapLayers } from '../resources/js/composables/useMapLayers.js';

console.log('══════════════════════════════════════════════════════════════════');
console.log('  RUNNING TESTS: Composables & State Management (Tahap 1)');
console.log('══════════════════════════════════════════════════════════════════\n');

let passCount = 0;
let failCount = 0;

function runTest(name, fn) {
  try {
    fn();
    console.log(`  ✅ PASS  ${name}`);
    passCount++;
  } catch (err) {
    console.error(`  ❌ FAIL  ${name}: ${err.message}`);
    failCount++;
  }
}

// -----------------------------------------------------------------------------
// 1. useTheme tests
// -----------------------------------------------------------------------------
runTest('useTheme: isDarkMode adalah singleton ref', () => {
  const theme1 = useTheme();
  const theme2 = useTheme();
  assert.strictEqual(theme1.isDarkMode, theme2.isDarkMode, 'isDarkMode harus referensi yang sama (singleton)');
});

runTest('useTheme: toggleDarkMode membalik state dan mengeksekusi callback', () => {
  const { isDarkMode, toggleDarkMode } = useTheme();
  const initial = isDarkMode.value;
  let callbackCalled = false;
  toggleDarkMode((val) => {
    callbackCalled = true;
    assert.strictEqual(val, !initial);
  });
  assert.strictEqual(isDarkMode.value, !initial);
  assert.strictEqual(callbackCalled, true);
  // Balikkan kembali
  toggleDarkMode();
  assert.strictEqual(isDarkMode.value, initial);
});

// -----------------------------------------------------------------------------
// 2. useChartManager tests
// -----------------------------------------------------------------------------
runTest('useChartManager: charts registry adalah singleton Map', () => {
  const mgr1 = useChartManager();
  const mgr2 = useChartManager();
  assert.strictEqual(mgr1.charts, mgr2.charts, 'Registry charts harus referensi Map yang sama');
});

runTest('useChartManager: destroyChart dan clearAllCharts membersihkan registry', () => {
  const { charts, destroyChart, clearAllCharts } = useChartManager();
  let destroyedId = null;
  const mockChart = {
    destroy: () => { destroyedId = 'test-chart'; }
  };
  charts.set('test-chart', mockChart);
  assert.strictEqual(charts.has('test-chart'), true);
  destroyChart('test-chart');
  assert.strictEqual(charts.has('test-chart'), false);
  assert.strictEqual(destroyedId, 'test-chart');

  // Multi chart cleanup
  charts.set('chart-a', { destroy: () => {} });
  charts.set('chart-b', { destroy: () => {} });
  assert.strictEqual(charts.size, 2);
  clearAllCharts();
  assert.strictEqual(charts.size, 0);
});

runTest('useChartManager: centerTextPlugin memiliki id centerText', () => {
  const { centerTextPlugin } = useChartManager();
  assert.strictEqual(centerTextPlugin.id, 'centerText');
  assert.strictEqual(typeof centerTextPlugin.beforeDraw, 'function');
});

// -----------------------------------------------------------------------------
// 3. useDashboardData tests
// -----------------------------------------------------------------------------
runTest('useDashboardData: seluruh state data adalah singleton reactive ref', () => {
  const data1 = useDashboardData();
  const data2 = useDashboardData();
  assert.strictEqual(data1.sources, data2.sources);
  assert.strictEqual(data1.analytics, data2.analytics);
  assert.strictEqual(data1.meta, data2.meta);
  assert.strictEqual(data1.geospatial, data2.geospatial);
  assert.strictEqual(data1.limitations, data2.limitations);
  assert.strictEqual(data1.stage6Quality, data2.stage6Quality);
  assert.strictEqual(data1.loading, data2.loading);
  assert.strictEqual(data1.loadError, data2.loadError);
  assert.strictEqual(data1.loadAttempt, data2.loadAttempt);
});

// -----------------------------------------------------------------------------
// 4. useDashboardFilters tests
// -----------------------------------------------------------------------------
runTest('useDashboardFilters: seluruh filter state adalah singleton reactive ref', () => {
  const f1 = useDashboardFilters();
  const f2 = useDashboardFilters();
  assert.strictEqual(f1.selectedYear, f2.selectedYear);
  assert.strictEqual(f1.selectedKapanewon, f2.selectedKapanewon);
  assert.strictEqual(f1.selectedKalurahan, f2.selectedKalurahan);
  assert.strictEqual(f1.selectedGrain, f2.selectedGrain);
  assert.strictEqual(f1.selectedAnalysisType, f2.selectedAnalysisType);
  assert.strictEqual(f1.selectedRiskClasses, f2.selectedRiskClasses);
  assert.strictEqual(f1.selectedStation, f2.selectedStation);
});

runTest('useDashboardFilters: activeChips dan isGlobalFilterActive reaktif terhadap perubahan filter', () => {
  const { selectedYear, selectedKapanewon, activeChips, isGlobalFilterActive, resetGlobalFilters } = useDashboardFilters();
  resetGlobalFilters();
  assert.strictEqual(isGlobalFilterActive.value, false);
  assert.strictEqual(activeChips.value.length, 0);

  selectedYear.value = '2023';
  assert.strictEqual(isGlobalFilterActive.value, true);
  assert.strictEqual(activeChips.value.some(c => c.id === 'year' && c.label.includes('2023')), true);

  selectedKapanewon.value = 'Sewon';
  assert.strictEqual(activeChips.value.some(c => c.id === 'kapanewon' && c.label.includes('Sewon')), true);

  resetGlobalFilters();
  assert.strictEqual(isGlobalFilterActive.value, false);
  assert.strictEqual(activeChips.value.length, 0);
});

runTest('useDashboardFilters: onFilterChange subscriber dipanggil saat applyGlobalFilters()', () => {
  const { onFilterChange, applyGlobalFilters } = useDashboardFilters();
  let subscriberCalled = false;
  const unsubscribe = onFilterChange(() => {
    subscriberCalled = true;
  });
  applyGlobalFilters();
  assert.strictEqual(subscriberCalled, true);
  unsubscribe();
});

runTest('useDashboardFilters: cascading filter antarwilayah berjalan dengan benar', () => {
  const { sources } = useDashboardData();
  const { selectedKapanewon, selectedKalurahan, onGlobalKalurahanChange, onGlobalKapanewonChange, selectKalurahanFromMap } = useDashboardFilters();

  sources.value = {
    dimWilayah: [
      { kecamatan: 'Sewon', desa: 'Panggungharjo' },
      { kecamatan: 'Bantul', desa: 'Bantul' }
    ]
  };

  // selectKalurahanFromMap otomatis mengatur selectedKalurahan dan menyelaraskan Kapanewon
  selectKalurahanFromMap('Panggungharjo');
  assert.strictEqual(selectedKalurahan.value, 'Panggungharjo');
  assert.strictEqual(selectedKapanewon.value, 'Sewon');

  // Jika Kapanewon diubah ke yang tidak memuat Kalurahan tersebut, Kalurahan direset ke 'all'
  selectedKapanewon.value = 'Bantul';
  onGlobalKapanewonChange();
  assert.strictEqual(selectedKalurahan.value, 'all');
});

// -----------------------------------------------------------------------------
// 5. useMapLayers tests
// -----------------------------------------------------------------------------
runTest('useMapLayers: activeLayers dan effectiveLayers bekerja sinkron', () => {
  const { activeLayers, effectiveLayers, toggleLayer, toggleAllLayers } = useMapLayers();
  const { selectedAnalysisType } = useDashboardFilters();

  selectedAnalysisType.value = 'all';
  activeLayers.value.settlement = false;
  assert.strictEqual(effectiveLayers.value.settlement, false);

  // Toggle layer
  toggleLayer('settlement');
  assert.strictEqual(activeLayers.value.settlement, true);
  assert.strictEqual(effectiveLayers.value.settlement, true);

  // Jika selectedAnalysisType aktif, effectiveLayers tetap true meski activeLayers false
  activeLayers.value.rainfall = false;
  selectedAnalysisType.value = 'rainfall';
  assert.strictEqual(effectiveLayers.value.rainfall, true);

  // Reset
  selectedAnalysisType.value = 'all';
  toggleAllLayers(true);
  assert.strictEqual(activeLayers.value.rainfall, true);
  assert.strictEqual(activeLayers.value.settlement, true);
});

runTest('useMapLayers: syncLayersWithMap memasang dan melepas layer ke instance Leaflet Map', () => {
  const { syncLayersWithMap, activeLayers } = useMapLayers();
  const addedLayers = new Set();
  const mockMap = {
    hasLayer: (layer) => addedLayers.has(layer),
    addLayer: (layer) => addedLayers.add(layer),
    removeLayer: (layer) => addedLayers.delete(layer)
  };

  const mockGroups = {
    rainfall: { id: 'grp-rainfall' },
    risk: { id: 'grp-risk' },
    settlement: { id: 'grp-settlement' },
    stations: { id: 'grp-stations' }
  };

  activeLayers.value.rainfall = true;
  activeLayers.value.risk = true;
  activeLayers.value.settlement = false;
  activeLayers.value.stations = true;

  syncLayersWithMap(mockMap, mockGroups);

  assert.strictEqual(mockMap.hasLayer(mockGroups.rainfall), true);
  assert.strictEqual(mockMap.hasLayer(mockGroups.risk), true);
  assert.strictEqual(mockMap.hasLayer(mockGroups.settlement), false);
  assert.strictEqual(mockMap.hasLayer(mockGroups.stations), true);
});

console.log('\n══════════════════════════════════════════════════════════════════');
console.log(`  HASIL PENGUJIAN COMPOSABLES: ${passCount} PASS, ${failCount} FAIL`);
console.log('══════════════════════════════════════════════════════════════════\n');

if (failCount > 0) {
  process.exit(1);
}
