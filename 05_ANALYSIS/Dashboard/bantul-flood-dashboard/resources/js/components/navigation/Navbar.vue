<script setup>
import { computed } from 'vue';
import { ChevronDown, Menu, Moon, Sun } from '@lucide/vue';
import { useTheme } from '../../composables/useTheme.js';
import { useDashboardFilters } from '../../composables/useDashboardFilters.js';
import { useDashboardData } from '../../composables/useDashboardData.js';

const props = defineProps({
  activeView: {
    type: String,
    default: 'overview'
  },
  activeTitle: {
    type: String,
    default: 'Beranda'
  },
  yearList: {
    type: Array,
    default: () => []
  },
  validKalGeo: {
    type: Number,
    default: 75
  },
  totalKal: {
    type: Number,
    default: 75
  }
});

const emit = defineEmits(['open-sidebar', 'toggle-theme', 'year-change', 'kapanewon-change']);

const { isDarkMode } = useTheme();
const { selectedYear, selectedKapanewon, kapanewonList } = useDashboardFilters();
const { meta } = useDashboardData();

const syncStatusText = computed(() => {
  const syncStatus = meta.value?.sync_cycle?.status;
  if (syncStatus === 'SYNCING') return 'Sinkronisasi Berjalan...';
  return `${props.validKalGeo}/${props.totalKal} Geometri Valid`;
});

const syncStatusTitle = computed(() => {
  const lastSync = meta.value?.updated_at_display || meta.value?.last_synced_at;
  if (lastSync) {
    return `Status validasi geospasial Stage 6 · Terakhir diperbarui: ${lastSync}`;
  }
  return 'Status validasi geospasial Stage 6';
});
</script>

<template>
  <header class="top-header">
    <div class="header-left">
      <button class="mobile-menu-btn" aria-label="Buka Menu" @click="$emit('open-sidebar')">
        <Menu :size="18" />
      </button>
      <nav class="header-breadcrumb" aria-label="Breadcrumb">
        <span class="breadcrumb-root">Bantul Flood</span>
        <span class="breadcrumb-sep">/</span>
        <span class="breadcrumb-current">{{ activeTitle }}</span>
      </nav>
    </div>

    <div class="header-right">
      <!-- Filter Dropdown Hanya Tampil di Beranda -->
      <template v-if="activeView === 'overview'">
        <!-- Quick Header Select: Tahun Analisis -->
        <div class="custom-select-wrap">
          <select
            v-model="selectedYear"
            class="custom-select"
            aria-label="Filter Tahun Analisis"
            @change="$emit('year-change')"
          >
            <option value="all">Semua Tahun</option>
            <option v-for="y in yearList" :key="y.value" :value="y.value" :disabled="!y.available">
              {{ y.label }}
            </option>
          </select>
          <ChevronDown :size="13" class="custom-select-chevron" />
        </div>

        <!-- Quick Header Select: Wilayah Fokus -->
        <div class="custom-select-wrap">
          <select
            v-model="selectedKapanewon"
            class="custom-select"
            aria-label="Filter Wilayah Fokus"
            @change="$emit('kapanewon-change')"
          >
            <option value="all">Seluruh Kapanewon (17)</option>
            <option v-for="k in kapanewonList" :key="k" :value="k">
              {{ k }}
            </option>
          </select>
          <ChevronDown :size="13" class="custom-select-chevron" />
        </div>

        <!-- Status Indicator Pill -->
        <div class="header-status-pill" :title="syncStatusTitle">
          <span class="status-pulse-dot"></span>
          <span>{{ syncStatusText }}</span>
        </div>
      </template>

      <!-- Dark Mode Toggle Button (Selalu Tampil) -->
      <button
        class="theme-toggle-btn"
        :title="isDarkMode ? 'Beralih ke Mode Terang' : 'Beralih ke Mode Gelap'"
        aria-label="Ganti Tema Tampilan"
        @click="$emit('toggle-theme')"
      >
        <Sun v-if="isDarkMode" :size="16" />
        <Moon v-else :size="16" />
      </button>
    </div>
  </header>
</template>
