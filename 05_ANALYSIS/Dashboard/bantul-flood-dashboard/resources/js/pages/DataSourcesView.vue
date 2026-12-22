<script setup>
import { computed } from 'vue';
import PageHero from '../components/PageHero.vue';
import { useDashboardData } from '../composables/useDashboardData.js';
import { normKey } from '../utils/formatters.js';
import { normalizeDataSourceMetadata, omitInactivePortalSource } from '../utils/dataSourceMetadata.js';
import { extractRainfallYears, extractSettlementYears, formatPeriodRange, getLatestYear, summarizeSettlementYear } from '../utils/periodMetadata.js';
import {
  AlertTriangle,
  CheckCircle2,
  Database,
  FileText,
  HelpCircle,
  Info
} from '@lucide/vue';

const props = defineProps({
  activeView: {
    type: String,
    default: 'quality'
  },
  wallpaperUrl: {
    type: String,
    default: '/images/Wallpaper%20Wisata%20Bantul.jpg'
  }
});

const { sources, analytics, geospatial, limitations, meta } = useDashboardData();

const rainfallYears = computed(() => extractRainfallYears(sources.value, analytics.value));
const rainfallPeriodRange = computed(() => formatPeriodRange(rainfallYears.value, 'Belum tersedia'));
const latestRainfallYear = computed(() => getLatestYear(rainfallYears.value, ''));
const settlementYears = computed(() => extractSettlementYears(sources.value, analytics.value, geospatial.value));
const settlementPeriodRange = computed(() => formatPeriodRange(settlementYears.value, 'Belum tersedia'));
const latestSettlementYear = computed(() => getLatestYear(settlementYears.value, ''));
const settlementTrendRange = computed(() =>
  formatPeriodRange((analytics.value.settlement ?? []).map((r) => String(r.tahun)), 'Belum tersedia')
);
const settlementKapanewonNames = computed(() => Array.from(new Set(
  (sources.value.dimWilayah ?? [])
    .map((d) => String(d?.kecamatan ?? '').trim())
    .filter(Boolean)
)));
const settlementCoverage = computed(() => {
  const total = settlementKapanewonNames.value.length;
  const summary = summarizeSettlementYear(
    sources.value.settlementKapanewonLong ?? [],
    latestSettlementYear.value,
    total
  );
  const validSet = new Set(summary.validNames.map(normKey));
  const pending = settlementKapanewonNames.value.filter((name) => !validSet.has(normKey(name)));
  return {
    ...summary,
    totalCount: total,
    pending,
    pct: total > 0 ? ((summary.validCount / total) * 100).toFixed(1) : '0.0',
    status: summary.validCount >= total && total > 0 ? 'Tervalidasi Penuh' : 'Data Berjalan'
  };
});
const rainfallAvailabilityNote = computed(() => latestRainfallYear.value
  ? `data curah hujan terbaru tersedia hingga tahun ${latestRainfallYear.value}`
  : 'data curah hujan belum tersedia');

const dataSourceRows = computed(() =>
  normalizeDataSourceMetadata(omitInactivePortalSource(meta.value?.dataSources ?? []))
);

const toneStyle = (tone) => {
  const map = {
    ok: 'background: rgba(16,185,129,.12); color: #047857; border: 1px solid rgba(16,185,129,.35);',
    warn: 'background: rgba(245,158,11,.14); color: #B45309; border: 1px solid rgba(245,158,11,.35);',
    danger: 'background: rgba(239,68,68,.12); color: #B91C1C; border: 1px solid rgba(239,68,68,.35);',
    muted: 'background: rgba(100,116,139,.12); color: #475569; border: 1px solid rgba(100,116,139,.35);'
  };
  return map[tone] ?? map.muted;
};

const heroMetricsQuality = computed(() => {
  const validKal = limitations.value?.kalurahanValidCount ?? 75;
  const totalKal = limitations.value?.kalurahanTotalCount ?? 75;
  const truncated = limitations.value?.truncatedSettlementGeometries ?? 0;
  return [
    { label: 'Dataset Aktif', value: '6 Sumber', note: 'WFS & REST API' },
    { label: 'Quality Gate', value: 'Stage 6–7', note: 'Terverifikasi Berjenjang' },
    { label: 'Geometri Valid', value: `${validKal} / ${totalKal}`, note: `${truncated} Terpotong (Utuh)` }
  ];
});

const heroMetricsAbout = computed(() => [
  { label: 'Fokus Sistem', value: 'Historis', note: 'Bukan Prediksi Dini' },
  { label: 'Cakupan Wilayah', value: 'Kab. Bantul', note: '17 Kapanewon' },
  { label: 'Penyelenggara', value: 'Diskominfo', note: 'Pemkab Bantul' }
]);
</script>

<template>
  <!-- =====================================================================
       HALAMAN 7: DATA & SUMBER (QUALITY GATE & DOKUMENTASI)
       ===================================================================== -->
  <template v-if="activeView === 'quality'">
    <!-- Hero Dokumentasi Data & Sumber -->
    <PageHero
      eyebrow="TATA KELOLA &amp; DOKUMENTASI DATA"
      title="Data, Sumber &amp; Validasi Kualitas"
      description="Dokumentasi resmi tata kelola data, inventarisasi sumber API WFS GeoServer dan REST API Satu Data, alur pemrosesan data aktual (pengambilan → validasi → penyimpanan → API Laravel → Vue/Leaflet), metadata kelengkapan, serta batasan metodologis sistem Bantul Flood Intelligence."
      :metrics="heroMetricsQuality"
      :wallpaper-url="wallpaperUrl"
    />

    <!-- 1. Sumber API dan Dataset Inventaris -->
    <article class="card-container">
      <span class="panel-title"><Database :size="15" /><span>Inventarisasi Sumber API &amp; Dataset Resmi</span></span>
      <p class="relation-subtitle" style="margin: 4px 0 14px 0;">
        Rincian sumber data primer dan sekunder yang terhubung ke dashboard Bantul Flood Intelligence melalui integrasi API WFS GeoServer, REST API Satu Data Bantul, dan relasi data analitik daerah.
      </p>
      <div class="top10-table-wrap">
        <table class="top10-table">
          <thead>
            <tr>
              <th>Sumber Data / Layer</th>
              <th>Penyedia / Asal Data</th>
              <th>Tipe &amp; Protokol</th>
              <th>Format Koordinat (CRS)</th>
              <th>Status Integrasi</th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td><strong>geonode:trisk_banjir</strong><br><span style="font-size: 10.5px; color: var(--text-muted);">Zonasi Mikro Tingkat Risiko Banjir BPBD</span></td>
              <td>Geoportal BPBD / Pemkab Bantul</td>
              <td>WFS 1.0.0 (OWS GeoServer GeoJSON)</td>
              <td>EPSG:4326 (WGS 84 Poligon)</td>
              <td><span class="badge-status-pill badge-status-primary">Sumber Peta WFS (API_PRIMARY)</span></td>
            </tr>
            <tr>
              <td><strong>geonode:poshujan_pt_5k</strong><br><span style="font-size: 10.5px; color: var(--text-muted);">Sebaran Pos Pemantau Hujan Spasial</span></td>
              <td>Geoportal DPUPKP / Pemkab Bantul</td>
              <td>WFS 1.0.0 (OWS GeoServer GeoJSON)</td>
              <td>EPSG:4326 (9 Titik Koordinat Resmi)</td>
              <td><span class="badge-status-pill badge-status-primary">Sumber Peta WFS (API_PRIMARY)</span></td>
            </tr>
            <tr>
              <td><strong>satu_data:curah_hujan_bulanan</strong><br><span style="font-size: 10.5px; color: var(--text-muted);">Deret Waktu Curah Hujan Bulanan &amp; Tahunan (API: data.bantulkab.go.id/api/indikator)</span></td>
              <td>Portal Satu Data Bantul (13 Indikator DPUPKP &amp; 9 Indikator BPP)</td>
              <td>REST API JSON (Sumber Mentah) &rarr; Tabel Tervalidasi ({{ rainfallPeriodRange }})</td>
              <td>Tabular Observasi (22 Indikator: 9 Terpetakan WFS, 13 Non-Koordinat)</td>
              <td><span class="badge-status-pill badge-status-validated">Data API Tervalidasi (VALIDATED_API)</span></td>
            </tr>
            <tr>
              <td><strong>statistik:stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kalurahan</strong><br><span style="font-size: 10.5px; color: var(--text-muted);">Kawasan Permukiman Rawan Banjir Kalurahan</span></td>
              <td>Geoportal DPUPKP Kabupaten Bantul</td>
              <td>WFS 1.0.0 (OWS GeoServer GeoJSON)</td>
              <td>EPSG:4326 (75 Kalurahan Valid 100%)</td>
              <td><span class="badge-status-pill badge-status-primary">Sumber Peta WFS (API_PRIMARY)</span></td>
            </tr>
          </tbody>
        </table>
      </div>
    </article>


    <!-- 3. Status & Kesegaran Sumber Data (meta.dataSources) -->
    <article class="card-container">
      <span class="panel-title"><Database :size="15" /><span>Status &amp; Kesegaran Sumber Data</span></span>
      <p class="relation-subtitle" style="margin: 4px 0 14px 0;">
        Status sinkronisasi berasal dari database operasional. Status sinkronisasi (SUCCESS/PARTIAL/FAILED/NO_SYNC_LOG) ditampilkan terpisah dari status cakupan data agar tidak saling disamarkan.
      </p>

      <div v-if="dataSourceRows.length === 0" class="empty-data-alert" role="status">
        <strong>Metadata sumber data belum tersedia.</strong>
        <p class="empty-data-sub" style="margin-top: 4px;">
          API dashboard tidak mengirim <code>meta.dataSources</code> atau sedang tidak dapat diakses. Data utama tetap ditampilkan dari sumber yang tersedia.
        </p>
      </div>

      <div v-else class="top10-table-wrap">
        <table class="top10-table">
          <thead>
            <tr>
              <th>Sumber Data</th>
              <th>Status Sinkronisasi</th>
              <th>Percobaan Terakhir</th>
              <th>Sukses Terakhir</th>
              <th>Periode Sumber</th>
              <th>Periode Tersimpan</th>
              <th>Jumlah Record</th>
              <th>Status Cakupan</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in dataSourceRows" :key="row.sourceName">
              <td>
                <strong>{{ row.sourceName }}</strong>
                <span v-if="row.sourceTypeLabel" style="display: block; font-size: 10.5px; color: var(--text-muted);">{{ row.sourceTypeLabel }}</span>
              </td>
              <td><span class="badge-status-pill" :style="toneStyle(row.syncTone)">{{ row.syncLabel }}</span></td>
              <td style="font-variant-numeric: tabular-nums;">{{ row.lastAttempt }}</td>
              <td style="font-variant-numeric: tabular-nums;">{{ row.lastSuccess }}</td>
              <td>{{ row.sourcePeriod }}</td>
              <td>{{ row.storedPeriod }}</td>
              <td style="text-align: right; font-variant-numeric: tabular-nums;">{{ row.recordCount }}</td>
              <td><span class="badge-status-pill" :style="toneStyle(row.coverageTone)">{{ row.coverageLabel }}</span></td>
            </tr>
          </tbody>
        </table>
      </div>
    </article>

    <!-- 4. Alur Pipeline Validasi & Pengolahan Data (Stage 1 – 7) -->
    <article class="card-container">
      <span class="panel-title"><Database :size="15" /><span>Alur Pemrosesan Data Aktual</span></span>
      <div class="pipeline-stepper" style="margin-top: 14px;">
        <div class="stepper-card">
          <span class="stepper-badge">01</span>
          <span class="stepper-name">Pengambilan API/WFS</span>
          <span class="stepper-desc">Satu Data Bantul REST API dan GeoServer WFS diambil sesuai jadwal atau permintaan pembaruan.</span>
        </div>
        <div class="stepper-card">
          <span class="stepper-badge">02</span>
          <span class="stepper-name">Pemeriksaan Respons</span>
          <span class="stepper-desc">HTTP status, struktur JSON/GeoJSON, geometri, dan jumlah fitur diperiksa sebelum diproses.</span>
        </div>
        <div class="stepper-card">
          <span class="stepper-badge">03</span>
          <span class="stepper-name">Validasi Data</span>
          <span class="stepper-desc">Rentang nilai, duplikasi, tahun/periode, NULL vs nol valid, dan toponimi divalidasi.</span>
        </div>
        <div class="stepper-card">
          <span class="stepper-badge">04</span>
          <span class="stepper-name">Standardisasi &amp; Integrasi</span>
          <span class="stepper-desc">Wilayah dinormalisasi ke master 75 Kalurahan/17 Kapanewon lalu digabungkan pada grain yang konsisten.</span>
        </div>
        <div class="stepper-card">
          <span class="stepper-badge">05</span>
          <span class="stepper-name">Penyimpanan</span>
          <span class="stepper-desc">PostgreSQL/PostGIS menyimpan data resmi; snapshot JSON/GeoJSON dipertahankan sebagai fallback.</span>
        </div>
        <div class="stepper-card">
          <span class="stepper-badge">06</span>
          <span class="stepper-name">API Internal Laravel</span>
          <span class="stepper-desc">Service Laravel menyusun /api/dashboard dan /api/geospatial/layers dari PostgreSQL/fallback.</span>
        </div>
        <div class="stepper-card" style="border-color: var(--blue-600)">
          <span class="stepper-badge" style="color: var(--blue-600)">07</span>
          <span class="stepper-name">Visualisasi Vue/Leaflet</span>
          <span class="stepper-desc">SPA Vue 3 menampilkan peta Leaflet, grafik Chart.js, dan tabel analitik.</span>
        </div>
      </div>
    </article>


  </template>

  <!-- =====================================================================
       HALAMAN 7: TENTANG (ABOUT)
       ===================================================================== -->
  <template v-if="activeView === 'quality' || activeView === 'about'">
    <PageHero
      v-if="activeView === 'about'"
      eyebrow="TENTANG INISIATIF"
      title="Bantul Flood Intelligence"
      description="Portal analitik data terpadu risiko banjir, curah hujan, dan keterpaparan permukiman Pemerintah Kabupaten Bantul yang diselenggarakan oleh Dinas Komunikasi dan Informatika."
      :metrics="heroMetricsAbout"
      :wallpaper-url="wallpaperUrl"
    />

    <div v-if="activeView === 'about'" class="two-col-grid">
      <article class="card-container">
        <span class="panel-title"><CheckCircle2 :size="15" color="#2563EB" /><span>Pertanyaan yang Dijawab oleh Dashboard</span></span>
        <p class="relation-subtitle" style="margin: 2px 0 10px 0;">
          Empat fokus analitik utama berbasis data historis dan observasional multi-sektor Kabupaten Bantul.
        </p>
        <div class="limitation-list">
          <div class="limitation-item">
            <span class="limitation-idx">01</span>
            <div class="limitation-text">
              <strong>Wilayah Mana dengan Titik Risiko Terbanyak?</strong>
              <p>Memetakan sebaran 249 zona mikro risiko banjir menurut Kapanewon dan Kalurahan untuk mengidentifikasi konsentrasi kerentanan tertinggi (seperti di Kapanewon Imogiri dan Pundong).</p>
            </div>
          </div>
          <div class="limitation-item">
            <span class="limitation-idx">02</span>
            <div class="limitation-text">
              <strong>Kapan Periode Puncak Curah Hujan Bulanan &amp; Tahunan?</strong>
              <p>Menganalisis deret waktu {{ rainfallPeriodRange }} dari 22 pos observasi Satu Data Bantul (9 stasiun berkoordinat spasial) untuk mengidentifikasi bulan puncak monsun (Januari) serta anomali fluktuasi tahunan.</p>
            </div>
          </div>
          <div class="limitation-item">
            <span class="limitation-idx">03</span>
            <div class="limitation-text">
              <strong>Berapa Luas Kawasan Permukiman Warga yang Terpapar?</strong>
              <p>Menyajikan luasan kawasan permukiman di zona rawan banjir beserta tren perubahannya pada periode {{ settlementPeriodRange }} di 75 Kalurahan (didukung pemantauan status data berjalan {{ latestSettlementYear || 'terbaru' }}).</p>
            </div>
          </div>
          <div class="limitation-item">
            <span class="limitation-idx">04</span>
            <div class="limitation-text">
              <strong>Bagaimana Relasi Indikator Multi-Sektor per-Kalurahan?</strong>
              <p>Menyandingkan tingkat risiko mikro, curah hujan wilayah, dan luasan permukiman secara komparatif non-kausal untuk mendukung perumusan prioritas penanganan daerah.</p>
            </div>
          </div>
        </div>
      </article>

      <article class="card-container">
        <span class="panel-title"><AlertTriangle :size="15" color="#E53935" /><span>Batasan Sistem &amp; Keterbatasan Metodologis</span></span>
        <p class="relation-subtitle" style="margin: 2px 0 10px 0;">
          Penegasan batas fungsi teknis sistem untuk mencegah kesalahan interpretasi dalam pengambilan keputusan.
        </p>
        <div class="limitation-list">
          <div class="limitation-item is-negative">
            <span class="limitation-idx">✕</span>
            <div class="limitation-text">
              <strong>Bukan Sistem Peringatan Dini Waktu Nyata (Real-Time EWS)</strong>
              <p>Dashboard tidak terhubung dengan sensor telemetri debit sungai atau alat pengukur muka air otomatis (AWLR) waktu nyata, sehingga tidak berfungsi sebagai sirine bahaya evakuasi instan.</p>
            </div>
          </div>
          <div class="limitation-item is-negative">
            <span class="limitation-idx">✕</span>
            <div class="limitation-text">
              <strong>Bukan Model Peramalan atau Prediksi Masa Depan</strong>
              <p>Sistem tidak menjalankan pemodelan hidrologi prediktif masa depan atau machine learning peramal cuaca; seluruh sajian berpijak pada data observasi historis dan kajian resmi yang terverifikasi.</p>
            </div>
          </div>
          <div class="limitation-item is-negative">
            <span class="limitation-idx">✕</span>
            <div class="limitation-text">
              <strong>Bukan Batas Administrasi Hukum atau Kajian Lapangan Mikro</strong>
              <p>Poligon 249 zona risiko mikro difungsikan sebagai unit kontrol kualitas analitik (QC_ONLY) dan tidak menggantikan batas peta administrasi hukum wilayah maupun survei teknis tapak lapangan.</p>
            </div>
          </div>
          <div class="limitation-item is-negative">
            <span class="limitation-idx">!</span>
            <div class="limitation-text">
              <strong>Keterbatasan Cakupan &amp; Ketersediaan Data Saat Ini</strong>
              <p>
                Pada kondisi ketersediaan data saat ini: (1) {{ rainfallAvailabilityNote }}; (2) data permukiman <strong>{{ latestSettlementYear }} mencakup {{ settlementCoverage.validCount }} dari {{ settlementCoverage.totalCount }} Kapanewon</strong><template v-if="settlementCoverage.pending.length > 0">, sementara {{ settlementCoverage.pending.length }} Kapanewon masih menunggu survei (<strong>{{ settlementCoverage.pending.join(', ') }}</strong>)</template>; (3) data risiko banjir tidak memiliki dimensi tahun (statis); (4) hanya <strong>9 dari 22 indikator API</strong> curah hujan yang memiliki titik spasial WFS; serta (5) saat ini <strong>belum tersedia</strong> data <strong>DEM/elevasi</strong>, <strong>data genangan banjir aktual historis</strong>, <strong>jaringan sungai terintegrasi</strong>, dan <strong>telemetri debit sungai</strong>.
              </p>
            </div>
          </div>
        </div>
      </article>
    </div>

    <!-- Diagram Alur Data Spasial -->
    <article v-if="activeView === 'about'" class="card-container">
      <span class="panel-title"><Database :size="15" /><span>Alur Pengolahan Data Spasial Bantul Flood Intelligence</span></span>
      <p class="relation-subtitle" style="margin: 2px 0 10px 0;">
        Siklus pengolahan data terpadu dari inventarisasi sumber resmi hingga penyajian dashboard eksekutif.
      </p>
      <div class="data-flow-diagram">
        <div class="flow-step-card">
          <span class="flow-step-num">1</span>
          <span class="flow-step-title">Sumber Data Resmi</span>
          <span class="flow-step-desc">Pengambilan langsung melalui koneksi API WFS GeoServer Geoportal Bantul dan REST API Satu Data Bantul, dengan resiliensi cache dan fallback berkas terverifikasi.</span>
        </div>
        <div class="flow-step-card">
          <span class="flow-step-num">2</span>
          <span class="flow-step-title">Pembersihan &amp; Validasi</span>
          <span class="flow-step-desc">Pemeriksaan integritas tipe data numerik, sanitasi desimal koma Indonesia, harmonisasi toponimi 75 Kalurahan &amp; 17 Kapanewon, serta konfirmasi datum CRS EPSG:4326.</span>
        </div>
        <div class="flow-step-card">
          <span class="flow-step-num">3</span>
          <span class="flow-step-title">Integrasi Non-Kausal</span>
          <span class="flow-step-desc">Penyusunan relasi bridge multi-sektor antara zonasi risiko mikro, deret waktu curah hujan, dan permukiman tanpa pemaksaan agregasi atau pembobotan sintetis.</span>
        </div>
        <div class="flow-step-card">
          <span class="flow-step-num">4</span>
          <span class="flow-step-title">Visualisasi Eksekutif</span>
          <span class="flow-step-desc">Penyajian antarmuka responsif dengan peta spasial interaktif Leaflet, visualisasi tren Chart.js, filter wilayah global, dan pelaporan metadata transparan untuk pimpinan daerah.</span>
        </div>
      </div>
    </article>

    <!-- Stack Teknologi & Kredit -->
    <article class="card-container">
      <span class="panel-title"><Info :size="15" /><span>Spesifikasi Arsitektur, Kolaborasi OPD &amp; Atribusi Media</span></span>
      <p style="font-size: 11.5px; color: var(--text-muted); margin: 2px 0 10px; line-height: 1.5;">
        Rincian teknologi yang dipakai, peran OPD dalam penyediaan data, dan atribusi media.
      </p>
      <div class="about-spec-grid">
        <div class="about-spec-item">
          <span class="about-spec-label">Arsitektur &amp; Tumpukan Teknologi</span>
          <span class="about-spec-value">
            Laravel 11 (Backend Engine &amp; REST Endpoint) · Vue.js 3 (Reactive Client) · Leaflet.js (Pemetaan Spasial Geospasial) · Chart.js (Grafik Analitik) · Vanilla CSS Variables (Sistem Desain).
          </span>
        </div>
        <div class="about-spec-item">
          <span class="about-spec-label">Penyelenggara &amp; Kolaborasi Lintas OPD</span>
          <span class="about-spec-value">
            Pemerintah Kabupaten Bantul melalui <strong>Dinas Komunikasi dan Informatika (Diskominfo)</strong>, bersinergi dengan <strong>BPBD Kabupaten Bantul</strong> dan <strong>Dinas PUPKP Kabupaten Bantul</strong>.
          </span>
        </div>
        <div class="about-spec-item">
          <span class="about-spec-label">Atribusi Data &amp; Lanskap Wilayah</span>
          <span class="about-spec-value">
            Layanan WFS Geoportal Bantul &amp; Portal Satu Data Bantul · Dokumentasi Fotografi Lanskap Alam Resmi Pemerintah Kabupaten Bantul.
          </span>
        </div>
      </div>
    </article>
  </template>
</template>
