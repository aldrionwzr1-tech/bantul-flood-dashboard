<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({
  eyebrow: {
    type: String,
    default: ''
  },
  title: {
    type: String,
    required: true
  },
  description: {
    type: String,
    required: true
  },
  metrics: {
    type: Array,
    default: () => []
  },
  wallpaperUrl: {
    type: String,
    default: ''
  },
  isOverview: {
    type: Boolean,
    default: false
  }
});

const imageLoaded = ref(false);
const imageError = ref(false);
const scrollOffset = ref(0);
let prefersReducedMotion = false;

const handleImageLoad = () => {
  imageLoaded.value = true;
};

const handleImageError = () => {
  imageError.value = true;
};

const onScroll = () => {
  if (prefersReducedMotion) return;
  const top = window.scrollY || window.pageYOffset || 0;
  // Subtle parallax: scale translation down
  if (top <= 400) {
    scrollOffset.value = Math.round(top * 0.18);
  }
};

onMounted(() => {
  prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (!prefersReducedMotion) {
    window.addEventListener('scroll', onScroll, { passive: true });
  }
});

onBeforeUnmount(() => {
  window.removeEventListener('scroll', onScroll);
});

const heroBgStyle = computed(() => {
  if (imageError.value || !props.wallpaperUrl) {
    return {
      background: 'linear-gradient(135deg, #0B1F3A 0%, #12305A 60%, #1E4976 100%)'
    };
  }
  return {};
});

const imageStyle = computed(() => {
  if (prefersReducedMotion) {
    return {};
  }
  return {
    transform: `translate3d(0, ${scrollOffset.value}px, 0)`
  };
});
</script>

<template>
  <section
    class="page-hero"
    :class="{ 'is-overview': isOverview }"
    :style="heroBgStyle"
    role="banner"
    aria-label="Banner Informasi Halaman"
  >
    <!-- Background Image with Parallax & Async Decoding -->
    <div v-if="wallpaperUrl && !imageError" class="hero-media-wrap">
      <img
        :src="wallpaperUrl"
        alt="Lanskap Wisata Alam Kabupaten Bantul"
        class="hero-media-img"
        :class="{ 'is-loaded': imageLoaded }"
        :style="imageStyle"
        loading="eager"
        decoding="async"
        @load="handleImageLoad"
        @error="handleImageError"
      />
    </div>

    <!-- WCAG AA Compliant Multi-Stop Navy Gradient Overlay -->
    <div class="hero-navy-overlay" aria-hidden="true"></div>

    <!-- Content Area: Title, Description, and Key Numbers -->
    <div class="hero-inner">
      <div class="hero-narrative">
        <span v-if="eyebrow" class="hero-eyebrow-text">{{ eyebrow }}</span>
        <h1 class="hero-main-title">{{ title }}</h1>
        <p class="hero-lead-desc">{{ description }}</p>
      </div>

      <!-- Key Numbers / Angka Kunci Chips (2-3 items) -->
      <div v-if="metrics && metrics.length > 0" class="hero-chips-wrap">
        <div
          v-for="(m, idx) in metrics"
          :key="idx"
          class="hero-chip-card"
        >
          <span class="hero-chip-label">{{ m.label }}</span>
          <span class="hero-chip-val">{{ m.value }}</span>
          <span v-if="m.note" class="hero-chip-sub">{{ m.note }}</span>
        </div>
      </div>
    </div>
  </section>
</template>

<style scoped>
.page-hero {
  position: relative;
  width: 100%;
  min-height: 175px;
  max-height: none;
  border-radius: var(--radius-xl, 14px);
  overflow: hidden;
  margin-bottom: 22px;
  display: flex;
  align-items: center;
  box-shadow: 0 10px 30px -10px rgba(11, 31, 58, 0.45);
  border: 1px solid rgba(255, 255, 255, 0.12);
  background-color: var(--navy-900, #0B1F3A);
}

.page-hero.is-overview {
  min-height: 240px;
}

.hero-media-wrap {
  position: absolute;
  inset: -15px 0 -15px 0;
  width: 100%;
  height: calc(100% + 30px);
  overflow: hidden;
  pointer-events: none;
  z-index: 1;
}

.hero-media-img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  object-position: center 38%;
  opacity: 0;
  transition: opacity 0.4s ease, transform 0.1s linear;
  will-change: transform;
}

.hero-media-img.is-loaded {
  opacity: 1;
}

/* Gradient Navy Overlay (75-90% opacity from left to right) */
.hero-navy-overlay {
  position: absolute;
  inset: 0;
  background: linear-gradient(
    90deg,
    rgba(11, 31, 58, 0.94) 0%,
    rgba(11, 31, 58, 0.88) 45%,
    rgba(11, 31, 58, 0.78) 100%
  );
  z-index: 2;
  pointer-events: none;
}

[data-theme="dark"] .hero-navy-overlay {
  background: linear-gradient(
    90deg,
    rgba(7, 19, 36, 0.96) 0%,
    rgba(7, 19, 36, 0.90) 50%,
    rgba(10, 26, 48, 0.84) 100%
  );
}

.hero-inner {
  position: relative;
  z-index: 3;
  width: 100%;
  padding: 24px 30px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 24px;
  flex-wrap: wrap;
}

.page-hero.is-overview .hero-inner {
  padding: 30px 34px;
}

.hero-narrative {
  max-width: 650px;
  min-width: 0;
  flex: 1 1 320px;
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.hero-eyebrow-text {
  font-size: 11px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.08em;
  color: #93C5FD;
}

.hero-main-title {
  margin: 0;
  font-size: 24px;
  font-weight: 800;
  line-height: 1.25;
  color: #FFFFFF;
  letter-spacing: -0.02em;
  overflow-wrap: break-word;
}

.page-hero.is-overview .hero-main-title {
  font-size: 26px;
}

.hero-lead-desc {
  margin: 0;
  font-size: 13px;
  line-height: 1.5;
  color: #E2E8F0;
  max-width: 600px;
}

.hero-chips-wrap {
  display: flex;
  align-items: center;
  gap: 12px;
  flex-shrink: 0;
  flex-wrap: wrap;
}

.hero-chip-card {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 3px;
  background: rgba(255, 255, 255, 0.10);
  backdrop-filter: blur(8px);
  -webkit-backdrop-filter: blur(8px);
  padding: 10px 16px;
  border-radius: var(--radius-md, 10px);
  border: 1px solid rgba(255, 255, 255, 0.16);
  min-width: 118px;
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.12);
}

.hero-chip-label {
  font-size: 11px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  color: #BFDBFE;
}

.hero-chip-val {
  font-size: 18px;
  font-weight: 800;
  color: #FFFFFF;
  letter-spacing: -0.01em;
  font-variant-numeric: tabular-nums;
}

.hero-chip-sub {
  font-size: 11px;
  color: #CBD5E1;
  font-weight: 500;
}

@media (max-width: 1024px) {
  .hero-inner {
    flex-direction: column;
    align-items: flex-start;
    padding: 20px 22px;
  }
  .page-hero {
    max-height: none;
    min-height: auto;
  }
  .hero-chips-wrap {
    width: 100%;
    flex-wrap: wrap;
    margin-top: 10px;
  }
}

@media (max-width: 640px) {
  .hero-main-title {
    font-size: 20px;
  }
  .page-hero.is-overview .hero-main-title {
    font-size: 21px;
  }
  .hero-chip-card {
    flex: 1 1 calc(50% - 12px);
  }
}
</style>
