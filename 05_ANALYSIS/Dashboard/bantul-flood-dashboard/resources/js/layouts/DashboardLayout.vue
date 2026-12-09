<script setup>
import { ref } from 'vue';
import Sidebar from '../components/navigation/Sidebar.vue';
import Navbar from '../components/navigation/Navbar.vue';
import ErrorBoundary from '../components/ErrorBoundary.vue';

const props = defineProps({
  activeView: {
    type: String,
    default: 'overview'
  },
  activeTitle: {
    type: String,
    default: 'Beranda'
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
  },
  dataAsOfDate: {
    type: String,
    default: 'Waktu pembaruan belum diketahui'
  }
});

const emit = defineEmits([
  'navigate',
  'update:sidebarOpen',
  'logo-error',
  'toggle-theme',
  'retry'
]);

const errorBoundaryRef = ref(null);

function clearErrorBoundary() {
  errorBoundaryRef.value?.clearError();
}

defineExpose({
  clearErrorBoundary
});
</script>

<template>
  <div class="app-shell">
    <!-- Mobile Drawer Backdrop -->
    <div
      class="sidebar-backdrop"
      :class="{ 'is-visible': sidebarOpen }"
      @click="$emit('update:sidebarOpen', false)"
    ></div>

    <!-- Sidebar -->
    <Sidebar
      :active-view="activeView"
      :sidebar-open="sidebarOpen"
      :logo-url="logoUrl"
      :wallpaper-url="wallpaperUrl"
      :logo-error="logoError"
      :wallpaper-error="wallpaperError"
      :modules="modules"
      @navigate="$emit('navigate', $event)"
      @logo-error="$emit('logo-error')"
    />

    <!-- Main Application Shell -->
    <main class="main-shell">
      <!-- Top Header Bar (Navigasi Utama & Kontrol Halaman) -->
      <Navbar
        :active-view="activeView"
        :active-title="activeTitle"
        :modules="modules"
        :logo-url="logoUrl"
        :logo-error="logoError"
        :valid-kal-geo="validKalGeo"
        :total-kal="totalKal"
        @navigate="$emit('navigate', $event)"
        @logo-error="$emit('logo-error')"
        @open-sidebar="$emit('update:sidebarOpen', true)"
        @toggle-theme="$emit('toggle-theme')"
      />

      <!-- Page Content Wrapper -->
      <div class="dashboard-content">
        <slot name="before-content" />

        <ErrorBoundary
          ref="errorBoundaryRef"
          @back-to-home="$emit('navigate', 'overview')"
          @retry="$emit('retry')"
        >
          <slot />
        </ErrorBoundary>
      </div>

      <!-- Application Footer -->
      <footer class="app-footer">
        <div>
          <span class="app-footer-brand">BANTUL FLOOD INTELLIGENCE</span> ·
          <span>Dinas Komunikasi dan Informatika Kabupaten Bantul</span>
        </div>
        <div>
          <span>Data Terakhir Diperbarui: <strong>{{ dataAsOfDate }}</strong> · Informasi analitik pendukung kebijakan dan mitigasi bencana</span>
        </div>
      </footer>
    </main>
  </div>
</template>
