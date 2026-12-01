import { computed, ref } from 'vue';
import { normKey } from '../utils/formatters.js';
import { useDashboardData } from './useDashboardData.js';

// Module-scoped singleton filter state
const selectedYear = ref('all');
const selectedKapanewon = ref('all');
const selectedKalurahan = ref('all');
const selectedGrain = ref('kalurahan'); // 'kalurahan' | 'kapanewon'
const selectedAnalysisType = ref('all'); // 'all' | 'rainfall' | 'settlement' | 'risk' | 'stations'
const selectedRiskClasses = ref(['Tinggi', 'Sedang', 'Rendah']);
const selectedStation = ref('all');

// UI-only filter helpers
const tempSelectedRiskClasses = ref(['Tinggi', 'Sedang', 'Rendah']);
const isRiskDropdownOpen = ref(false);

// Registry of filter change subscribers
const filterSubscribers = new Set();

export function useDashboardFilters() {
  const { sources } = useDashboardData();

  function onFilterChange(callback) {
    if (typeof callback === 'function') {
      filterSubscribers.add(callback);
      return () => filterSubscribers.delete(callback);
    }
    return () => {};
  }

  function applyGlobalFilters() {
    filterSubscribers.forEach(cb => {
      try {
        cb();
      } catch (e) {
        console.error('[useDashboardFilters] Error running filter subscriber:', e);
      }
    });
  }

  // Master Kapanewon List (17 Kapanewons)
  const kapanewonList = computed(() => {
    const list = new Set();
    (sources.value.dimWilayah ?? []).forEach(row => {
      if (row.kecamatan) list.add(row.kecamatan.trim());
    });
    if (list.size === 0) {
      (sources.value.kapanewon ?? []).forEach(row => {
        if (row.wilayah) list.add(row.wilayah.trim());
      });
    }
    return Array.from(list).sort((a, b) => a.localeCompare(b, 'id-ID'));
  });

  // Available Kalurahan List (Cascading according to selected Kapanewon)
  const availableKalurahanList = computed(() => {
    const rows = sources.value.dimWilayah ?? [];
    if (selectedKapanewon.value === 'all') {
      const uniqueDesa = Array.from(new Set(rows.map(r => (r?.desa || r?.wilayah_kalurahan || r?.kalurahan || '').trim()).filter(Boolean)));
      return uniqueDesa.sort((a, b) => a.localeCompare(b, 'id-ID'));
    }
    const targetNorm = normKey(selectedKapanewon.value);
    const filtered = rows
      .filter(r => normKey(r?.kecamatan || r?.kapanewon) === targetNorm)
      .map(r => (r?.desa || r?.wilayah_kalurahan || r?.kalurahan || '').trim())
      .filter(Boolean);
    return Array.from(new Set(filtered)).sort((a, b) => a.localeCompare(b, 'id-ID'));
  });

  const isRegionFiltered = computed(() =>
    selectedKapanewon.value !== 'all' || selectedKalurahan.value !== 'all'
  );

  const activeRegionName = computed(() => {
    if (selectedKalurahan.value !== 'all') return `Kalurahan ${selectedKalurahan.value}`;
    if (selectedKapanewon.value !== 'all') return `Kapanewon ${selectedKapanewon.value}`;
    return 'Kabupaten Bantul (Semua Wilayah)';
  });

  const activeRegionContext = computed(() => {
    if (selectedKalurahan.value !== 'all') return `Kapanewon ${selectedKapanewon.value} · Kabupaten Bantul`;
    if (selectedKapanewon.value !== 'all') return `${availableKalurahanList.value.length} Kalurahan · Kabupaten Bantul`;
    return '75 Kalurahan · 17 Kapanewon';
  });

  const activeChips = computed(() => {
    const chips = [];
    if (selectedYear.value !== 'all') {
      chips.push({ id: 'year', label: `Tahun: ${selectedYear.value}` });
    }
    if (selectedKapanewon.value !== 'all') {
      chips.push({ id: 'kapanewon', label: `Kapanewon: ${selectedKapanewon.value}` });
    }
    if (selectedKalurahan.value !== 'all') {
      chips.push({ id: 'kalurahan', label: `Kalurahan: ${selectedKalurahan.value}` });
    }
    if (selectedAnalysisType.value !== 'all') {
      const typeLabelMap = {
        rainfall: 'Curah Hujan',
        settlement: 'Permukiman',
        risk: 'Risiko Banjir',
        stations: 'Stasiun Hujan'
      };
      const typeLabel = typeLabelMap[selectedAnalysisType.value] || selectedAnalysisType.value;
      chips.push({ id: 'type', label: `Fokus: ${typeLabel}` });
    }
    if (selectedRiskClasses.value.length < 3) {
      chips.push({ id: 'riskClasses', label: `Kelas: ${selectedRiskClasses.value.join(', ')}` });
    }
    if (selectedStation.value !== 'all') {
      chips.push({ id: 'station', label: `Stasiun: ${selectedStation.value}` });
    }
    return chips;
  });

  const isGlobalFilterActive = computed(() => {
    return selectedKapanewon.value !== 'all' ||
      selectedKalurahan.value !== 'all' ||
      selectedYear.value !== 'all' ||
      selectedAnalysisType.value !== 'all' ||
      selectedGrain.value !== 'kalurahan' ||
      selectedRiskClasses.value.length < 3 ||
      selectedStation.value !== 'all';
  });

  function removeChip(id) {
    if (id === 'year') {
      selectedYear.value = 'all';
    }
    if (id === 'kapanewon') {
      selectedKapanewon.value = 'all';
      selectedKalurahan.value = 'all';
    }
    if (id === 'kalurahan') {
      selectedKalurahan.value = 'all';
    }
    if (id === 'type') {
      selectedAnalysisType.value = 'all';
    }
    if (id === 'riskClasses') {
      selectedRiskClasses.value = ['Tinggi', 'Sedang', 'Rendah'];
      tempSelectedRiskClasses.value = ['Tinggi', 'Sedang', 'Rendah'];
    }
    if (id === 'station') {
      selectedStation.value = 'all';
    }
    applyGlobalFilters();
  }

  function handleGrainChange(grain) {
    selectedGrain.value = grain;
    if (grain === 'kapanewon' && selectedKalurahan.value !== 'all') {
      selectedKalurahan.value = 'all';
    }
    applyGlobalFilters();
  }

  function onGlobalKapanewonChange() {
    if (selectedKapanewon.value !== 'all') {
      if (selectedKalurahan.value !== 'all') {
        const targetKap = normKey(selectedKapanewon.value);
        const targetKal = normKey(selectedKalurahan.value);
        const validMatch = (sources.value.dimWilayah ?? []).some(
          r => normKey(r.kecamatan) === targetKap && normKey(r.desa) === targetKal
        );
        if (!validMatch) selectedKalurahan.value = 'all';
      }
    } else {
      selectedKalurahan.value = 'all';
    }
    applyGlobalFilters();
  }

  function onGlobalKalurahanChange() {
    if (selectedKalurahan.value !== 'all') {
      const targetKal = normKey(selectedKalurahan.value);
      const dim = (sources.value.dimWilayah ?? []).find(r => normKey(r.desa) === targetKal);
      if (dim?.kecamatan) {
        selectedKapanewon.value = dim.kecamatan.trim();
      }
    }
    applyGlobalFilters();
  }

  function selectKalurahanFromMap(kalName) {
    if (!kalName) return;
    selectedKalurahan.value = kalName;
    onGlobalKalurahanChange();
  }

  function resetGlobalFilters() {
    selectedYear.value = 'all';
    selectedKapanewon.value = 'all';
    selectedKalurahan.value = 'all';
    selectedAnalysisType.value = 'all';
    selectedGrain.value = 'kalurahan';
    selectedRiskClasses.value = ['Tinggi', 'Sedang', 'Rendah'];
    tempSelectedRiskClasses.value = ['Tinggi', 'Sedang', 'Rendah'];
    selectedStation.value = 'all';
    applyGlobalFilters();
  }

  // Risk dropdown helpers
  function toggleRiskDropdown() {
    if (!isRiskDropdownOpen.value) {
      tempSelectedRiskClasses.value = [...selectedRiskClasses.value];
      isRiskDropdownOpen.value = true;
    } else {
      isRiskDropdownOpen.value = false;
    }
  }

  function closeRiskDropdown() {
    isRiskDropdownOpen.value = false;
    tempSelectedRiskClasses.value = [...selectedRiskClasses.value];
  }

  function toggleTempRiskClass(className) {
    const idx = tempSelectedRiskClasses.value.indexOf(className);
    if (idx > -1) {
      tempSelectedRiskClasses.value.splice(idx, 1);
    } else {
      tempSelectedRiskClasses.value.push(className);
    }
  }

  function selectAllTempRiskClasses() {
    tempSelectedRiskClasses.value = ['Tinggi', 'Sedang', 'Rendah'];
  }

  function resetRiskClassesFilter() {
    tempSelectedRiskClasses.value = ['Tinggi', 'Sedang', 'Rendah'];
    selectedRiskClasses.value = ['Tinggi', 'Sedang', 'Rendah'];
    isRiskDropdownOpen.value = false;
    applyGlobalFilters();
  }

  function applyRiskClassesFilter() {
    selectedRiskClasses.value = [...tempSelectedRiskClasses.value];
    isRiskDropdownOpen.value = false;
    applyGlobalFilters();
  }

  return {
    selectedYear,
    selectedKapanewon,
    selectedKalurahan,
    selectedGrain,
    selectedAnalysisType,
    selectedRiskClasses,
    selectedStation,
    tempSelectedRiskClasses,
    isRiskDropdownOpen,
    activeChips,
    isGlobalFilterActive,
    kapanewonList,
    availableKalurahanList,
    isRegionFiltered,
    activeRegionName,
    activeRegionContext,
    onFilterChange,
    applyGlobalFilters,
    resetGlobalFilters,
    removeChip,
    handleGrainChange,
    onGlobalKapanewonChange,
    onGlobalKalurahanChange,
    selectKalurahanFromMap,
    toggleRiskDropdown,
    closeRiskDropdown,
    toggleTempRiskClass,
    selectAllTempRiskClasses,
    resetRiskClassesFilter,
    applyRiskClassesFilter
  };
}
