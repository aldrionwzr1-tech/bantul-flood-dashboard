import { ref } from 'vue';

// Module-scoped singleton state
const isDarkMode = ref(false);
let isInitialized = false;

export function useTheme() {
  function initTheme() {
    if (typeof window === 'undefined' || typeof document === 'undefined') return;
    if (isInitialized) return;
    isInitialized = true;

    const savedTheme = localStorage.getItem('theme');
    if (savedTheme === 'dark' || (!savedTheme && window.matchMedia?.('(prefers-color-scheme: dark)')?.matches)) {
      isDarkMode.value = true;
      syncThemeWithDom('dark');
    } else {
      isDarkMode.value = false;
      syncThemeWithDom('light');
    }
  }

  function syncThemeWithDom(theme) {
    if (typeof document === 'undefined') return;
    const targetTheme = theme || (isDarkMode.value ? 'dark' : 'light');
    if (targetTheme === 'dark') {
      document.documentElement.setAttribute('data-theme', 'dark');
    } else {
      document.documentElement.removeAttribute('data-theme');
    }
  }

  function toggleDarkMode(callback) {
    isDarkMode.value = !isDarkMode.value;
    const targetTheme = isDarkMode.value ? 'dark' : 'light';
    if (typeof localStorage !== 'undefined') {
      localStorage.setItem('theme', targetTheme);
    }
    syncThemeWithDom(targetTheme);
    if (typeof callback === 'function') {
      callback(isDarkMode.value);
    }
  }

  return {
    isDarkMode,
    initTheme,
    toggleDarkMode,
    syncThemeWithDom
  };
}
