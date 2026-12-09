<script setup>
import { computed } from 'vue';
import {
  Activity,
  CloudRain,
  Database,
  GitFork,
  MapPinned,
  ShieldAlert
} from '@lucide/vue';

const props = defineProps({
  activeView: {
    type: String,
    default: 'overview'
  },
  sidebarOpen: {
    type: Boolean,
    default: false
  },
  logoUrl: {
    type: String,
    default: '/images/Logo%20Kabupaten%20Bantul.png'
  },
  wallpaperUrl: {
    type: String,
    default: '/images/Wallpaper%20Wisata%20Bantul.jpg'
  },
  logoError: {
    type: Boolean,
    default: false
  },
  wallpaperError: {
    type: Boolean,
    default: false
  },
  modules: {
    type: Array,
    default: () => []
  }
});

const emit = defineEmits(['navigate', 'logo-error']);

const defaultMenus = [
  { id: 'overview', label: 'Beranda', icon: Activity, aliases: ['overview'] },
  { id: 'risk', label: 'Risiko Banjir', icon: ShieldAlert, aliases: ['risk'] },
  { id: 'rainfall', label: 'Curah Hujan', icon: CloudRain, aliases: ['rainfall'] },
  { id: 'geospatial', label: 'Permukiman Rawan', icon: MapPinned, aliases: ['geospatial', 'settlement', 'stations'] },
  { id: 'analytics', label: 'Analisis Data', icon: GitFork, aliases: ['analytics', 'relation'] },
  { id: 'quality', label: 'Sumber Data', icon: Database, aliases: ['quality', 'about'] }
];

const menuItems = computed(() => {
  return props.modules && props.modules.length > 0 ? props.modules : defaultMenus;
});

function isMenuActive(item) {
  if (props.activeView === item.id) return true;
  if (Array.isArray(item.aliases)) {
    return item.aliases.includes(props.activeView);
  }
  return false;
}

function handleNavigate(id) {
  emit('navigate', id);
}
</script>

<template>
  <aside class="sidebar" :class="{ 'is-open': sidebarOpen }">
    <!-- Background Wallpaper Bantul (Bagian Kiri Dashboard) -->
    <div
      v-if="!wallpaperError"
      class="sidebar-wallpaper-bg"
      :style="{ backgroundImage: `url('${wallpaperUrl}')` }"
    ></div>

    <div class="sidebar-header">
      <div
        v-if="!wallpaperError"
        class="sidebar-brand-wallpaper-strip"
        :style="{ backgroundImage: `url('${wallpaperUrl}')` }"
      ></div>
      <a
        class="brand-wrapper"
        :class="{ 'is-active': activeView === 'executive-summary' }"
        :aria-current="activeView === 'executive-summary' ? 'page' : undefined"
        title="Buka Ringkasan Eksekutif Bantul Flood Intelligence"
        href="#"
        @click.prevent="handleNavigate('executive-summary')"
      >
        <!-- Logo with Error Fallback "BF" (52x52px, rounded 12px, 12% bg) -->
        <img
          v-if="!logoError"
          :src="logoUrl"
          width="52"
          height="52"
          alt="Logo Kabupaten Bantul"
          class="brand-logo-img"
          @error="$emit('logo-error')"
        />
        <div v-else class="brand-logo-fallback">BF</div>

        <div class="brand-titles">
          <span class="brand-name">Bantul</span>
          <span class="brand-subtitle">Flood Intelligence</span>
          <span class="brand-motto">Data · Analitik · Aksi</span>
        </div>
      </a>

      <div class="sidebar-org-tag">
        <span class="sidebar-org-dot"></span>
        <span>DISKOMINFO KABUPATEN BANTUL</span>
      </div>
    </div>

    <!-- Navigation Menu (6 Menu Utama) -->
    <nav class="sidebar-nav" aria-label="Navigasi Menu">
      <span class="nav-section-title">Menu Utama</span>
      <button
        v-for="mod in menuItems"
        :key="mod.id"
        class="sidebar-nav-item"
        :class="{ 'is-active': isMenuActive(mod) }"
        :aria-current="isMenuActive(mod) ? 'page' : undefined"
        @click="handleNavigate(mod.id)"
      >
        <component :is="mod.icon" :size="17" class="nav-icon" />
        <span class="nav-label">{{ mod.label }}</span>
      </button>
    </nav>

    <!-- Sidebar Footer with Subtle Wallpaper Overlay -->
    <div class="sidebar-footer">
      <div
        v-if="!wallpaperError"
        class="sidebar-wallpaper-overlay"
        :style="{ backgroundImage: `url('${wallpaperUrl}')` }"
      ></div>
      <div class="sidebar-footer-content">
        <span class="sidebar-footer-title">Analitik Terpadu</span>
        <span class="sidebar-footer-sub">Hujan · Risiko Banjir · Permukiman</span>
      </div>
    </div>
  </aside>
</template>
