<script setup>
import { computed } from 'vue';
import { Menu, Moon, Sun } from '@lucide/vue';
import { useTheme } from '../../composables/useTheme.js';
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
  modules: {
    type: Array,
    default: () => []
  },
  logoUrl: {
    type: String,
    default: '/images/Logo%20Kabupaten%20Bantul.png'
  },
  logoError: {
    type: Boolean,
    default: false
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

const emit = defineEmits([
  'navigate',
  'logo-error',
  'open-sidebar',
  'toggle-theme'
]);

function isMenuActive(item) {
  if (props.activeView === item.id) return true;
  if (Array.isArray(item.aliases)) {
    return item.aliases.includes(props.activeView);
  }
  return false;
}

const { isDarkMode } = useTheme();
const { meta } = useDashboardData();

const syncStatusText = computed(() => {
  const syncStatus = meta.value?.sync_cycle?.status;
  if (syncStatus === 'SYNCING') return 'Sinkronisasi Berjalan...';
  return `Cakupan: ${props.validKalGeo}/${props.totalKal} Kalurahan`;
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

      <a
        class="top-brand-link"
        :class="{ 'is-active': activeView === 'executive-summary' }"
        :aria-current="activeView === 'executive-summary' ? 'page' : undefined"
        title="Buka Ringkasan Eksekutif Bantul Flood Intelligence"
        href="#"
        @click.prevent="$emit('navigate', 'executive-summary')"
      >
        <img
          v-if="!logoError"
          :src="logoUrl"
          width="32"
          height="32"
          alt="Logo Kabupaten Bantul"
          class="top-brand-logo"
          @error="$emit('logo-error')"
        />
        <div v-else class="top-brand-fallback">BF</div>
        <div class="top-brand-text">
          <span class="top-brand-name">Bantul Flood</span>
          <span class="top-brand-sub">Intelligence</span>
        </div>
      </a>

      <nav class="top-nav-links" aria-label="Navigasi Utama">
        <button
          v-for="mod in modules"
          :key="mod.id"
          type="button"
          class="top-nav-item"
          :class="{ 'is-active': isMenuActive(mod) }"
          :aria-current="isMenuActive(mod) ? 'page' : undefined"
          @click="$emit('navigate', mod.id)"
        >
          <component :is="mod.icon" :size="15" class="top-nav-icon" />
          <span>{{ mod.label }}</span>
        </button>
      </nav>
    </div>

    <div class="header-right">
      <!-- Status Indicator Pill -->
      <div class="header-status-pill" :title="syncStatusTitle">
        <span class="status-pulse-dot"></span>
        <span>{{ syncStatusText }}</span>
      </div>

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
