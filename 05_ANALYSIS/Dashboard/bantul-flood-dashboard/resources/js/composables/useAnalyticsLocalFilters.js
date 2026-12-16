import { computed, ref } from 'vue';
import { useDashboardData } from './useDashboardData.js';
import { useDashboardFilters } from './useDashboardFilters.js';
import { createRegionFilter } from './useRegionFilterFactory.js';

/**
 * Filter LOKAL halaman Analisis Data: tahun + wilayah.
 * State per-instance; nilai awal dari global saat mount.
 */
export function useAnalyticsLocalFilters() {
  const { sources } = useDashboardData();
  const { selectedYear, selectedKapanewon, selectedKalurahan } = useDashboardFilters();

  const tahun = ref(String(selectedYear.value ?? 'all'));
  const region = createRegionFilter({
    dimWilayah: computed(() => sources.value.dimWilayah ?? []),
    initial: 'global',
    global: { kapanewon: selectedKapanewon, kalurahan: selectedKalurahan }
  });

  function reset() {
    tahun.value = 'all';
    region.reset();
  }

  return { ...region, tahun, reset };
}
