<script setup>
import { computed } from 'vue';
import PageHero from '../components/PageHero.vue';
import { useDashboardData } from '../composables/useDashboardData.js';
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

const { limitations } = useDashboardData();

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
      description="Dokumentasi resmi tata kelola data, inventarisasi sumber API WFS GeoServer dan REST API Satu Data, alur pengolahan pipeline Stage 1–7, pemisahan 6 dimensi quality gate, metadata kelengkapan, serta batasan metodologis sistem Bantul Flood Intelligence."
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
              <td>REST API JSON (Sumber Mentah) &rarr; Tabel Tervalidasi (2021–2025)</td>
              <td>Tabular Observasi (22 Indikator: 9 Terpetakan WFS, 13 Non-Koordinat)</td>
              <td><span class="badge-status-pill badge-status-validated">Data API Tervalidasi (VALIDATED_API)</span></td>
            </tr>
            <tr>
              <td><strong>dim_wilayah (Master Wilayah Terstandarisasi)</strong><br><span style="font-size: 10.5px; color: var(--text-muted);">Registri Baku 75 Kalurahan &amp; 17 Kapanewon</span></td>
              <td>Ekstraksi Fitur WFS Risiko &amp; Standarisasi BPS/Pemkab</td>
              <td>In-Memory Master Registry (Backend Service)</td>
              <td>Tabular Administrasi (Kode &amp; Toponimi Baku)</td>
              <td><span class="badge-status-pill badge-status-standardized">Wilayah Terstandarisasi</span></td>
            </tr>
            <tr>
              <td><strong>statistik:stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kalurahan</strong><br><span style="font-size: 10.5px; color: var(--text-muted);">Kawasan Permukiman Rawan Banjir Kalurahan</span></td>
              <td>Geoportal DPUPKP Kabupaten Bantul</td>
              <td>WFS 1.0.0 (OWS GeoServer GeoJSON)</td>
              <td>EPSG:4326 (75 Kalurahan Valid 100%)</td>
              <td><span class="badge-status-pill badge-status-primary">Sumber Peta WFS (API_PRIMARY)</span></td>
            </tr>
            <tr>
              <td><strong>derived:idw_curah_hujan_tahunan_2025</strong><br><span style="font-size: 10.5px; color: var(--text-muted);">Estimasi Spasial Curah Hujan IDW 2025 (Hasil Olahan — Bukan Pengukuran Langsung)</span></td>
              <td>Olahan Internal (Input: API Satu Data Bantul &amp; 8 Stasiun Spasial Valid WFS 2025)</td>
              <td>Interpolasi Spasial IDW Power-2 (Output: 75 Kalurahan, Periode 2025)</td>
              <td>EPSG:4326 (75 Poligon Kalurahan, mm/tahun)</td>
              <td><span class="badge-status-pill badge-status-bridge">Hasil Olahan Estimasi (ESTIMASI_SPASIAL_IDW)</span></td>
            </tr>
            <tr>
              <td><strong>integrated_risk_settlement_bridge</strong><br><span style="font-size: 10.5px; color: var(--text-muted);">Penyesuaian Relasi Risiko Zonasi Mikro ke Kalurahan</span></td>
              <td>Pipeline Integrasi Bantul Flood Intelligence (Diskominfo)</td>
              <td>Cross-Sector Relational Bridge (In-Memory Join)</td>
              <td>Atribut Validasi (Unit Analisis Zonasi Mikro)</td>
              <td><span class="badge-status-pill badge-status-bridge">Integrasi Lintas Sektor (STAGE_3_INTEGRATED)</span></td>
            </tr>
          </tbody>
        </table>
      </div>
    </article>

    <!-- 2. Metadata, Periode, Satuan, dan Kelengkapan Data -->
    <article class="card-container">
      <span class="panel-title"><FileText :size="15" /><span>Metadata, Periode, Satuan, dan Kelengkapan Data</span></span>
      <div class="top10-table-wrap" style="margin-top: 14px;">
        <table class="top10-table">
          <thead>
            <tr>
              <th>Komponen Data</th>
              <th>Cakupan Periode</th>
              <th>Satuan</th>
              <th>Tingkat Agregasi</th>
              <th>Kelengkapan Record &amp; Geometri</th>
              <th>Status Validasi Berjenjang</th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td><strong>Indikator TRISK Banjir</strong></td>
              <td>Kajian Risiko Statis BPBD</td>
              <td>Skor Indeks (1–3 Kategori; 1.0–5.0 Komposit)</td>
              <td>249 Zonasi Mikro (Mencakup 75 Kalurahan)</td>
              <td>249/249 Fitur Geometri Valid (Mencakup 75 Kalurahan)</td>
              <td><span class="badge-status-pill badge-status-bridge">Lulus Skema &amp; WFS (QC_ONLY)</span></td>
            </tr>
            <tr>
              <td><strong>Curah Hujan Bulanan &amp; Tahunan</strong></td>
              <td>2021–2025 (5 Tahun Observasi · Data 2026 Belum Tersedia)</td>
              <td>Milimeter (mm)</td>
              <td>22 Indikator API (13 DPUPKP, 9 BPP) · 1.430 Total Record (1.320 Bulanan, 110 Tahunan)</td>
              <td>1.430 total record = 1.064 data valid (termasuk 111 nilai nol valid, bukan kategori terpisah) + 366 data NULL/no-data · 9 berkoordinat WFS</td>
              <td><span class="badge-status-pill badge-status-validated">Data API Tervalidasi (Sumber Observasi)</span></td>
            </tr>
            <tr>
              <td><strong>Estimasi Spasial Curah Hujan IDW 2025</strong><br><span style="font-size: 10.5px; color: var(--text-muted);"><code>derived:idw_curah_hujan_tahunan_2025</code></span></td>
              <td>2025 (Estimasi Tahunan)</td>
              <td>Milimeter/tahun (mm/tahun)</td>
              <td>75 Kalurahan (Input Spasial: 8 Stasiun Valid 2025)</td>
              <td>75/75 Kalurahan terestimasi IDW Power-2 (bukan pengukuran sensor langsung pada setiap Kalurahan)</td>
              <td><span class="badge-status-pill badge-status-bridge">Hasil Olahan / Estimasi Spasial IDW</span></td>
            </tr>
            <tr>
              <td><strong>Kawasan Permukiman Rawan</strong></td>
              <td>2020–2023 (Tren Resmi) · 2024 (Data Berjalan)</td>
              <td>Hektare (ha)</td>
              <td>75 Kalurahan &amp; 17 Kapanewon</td>
              <td>2020–2023: 75/75 Kalurahan (100% Lengkap); 2024: 13/17 Kapanewon (76,5% Berjalan)</td>
              <td><span class="badge-status-pill badge-status-partial">Lulus WFS Geometri (Atribut 2024 Parsial)</span></td>
            </tr>
            <tr>
              <td><strong>Stasiun Pemantau Hujan</strong></td>
              <td>2021–2025 (Operasional Aktif)</td>
              <td>Titik Koordinat (Point)</td>
              <td>9 Titik Pemantauan Resmi</td>
              <td>9/9 Titik WFS Berkoordinat Presisi (Cakupan Spasial 9 dari 22 Pos Bantul)</td>
              <td><span class="badge-status-pill badge-status-validated">Lulus CRS &amp; Bounding Box</span></td>
            </tr>
            <tr>
              <td><strong>Master Administrasi Wilayah</strong></td>
              <td>Referensi Baku Pemkab Bantul</td>
              <td>Kode &amp; Toponimi Resmi</td>
              <td>75 Kalurahan, 17 Kapanewon</td>
              <td>100% (75/75 Kalurahan &amp; 17/17 Kapanewon Terpetakan)</td>
              <td><span class="badge-status-pill badge-status-standardized">Lulus Toponimi Terstandarisasi</span></td>
            </tr>
          </tbody>
        </table>
      </div>
    </article>

    <!-- 3. Alur Pipeline Validasi & Pengolahan Data (Stage 1 – 7) -->
    <article class="card-container">
      <span class="panel-title"><Database :size="15" /><span>Alur Pipeline Validasi &amp; Pengolahan Data (Stage 1 – 7)</span></span>
      <div class="pipeline-stepper" style="margin-top: 14px;">
        <div class="stepper-card">
          <span class="stepper-badge">Stage 1</span>
          <span class="stepper-name">Pengumpulan &amp; Profiling</span>
          <span class="stepper-desc">Inventarisasi awal dataset spreadsheet cuaca, risiko, dan permukiman dari OPD terkait, serta penyiapan konektor API WFS dan Geoportal.</span>
        </div>
        <div class="stepper-card">
          <span class="stepper-badge">Stage 2</span>
          <span class="stepper-name">Validasi &amp; Standar</span>
          <span class="stepper-desc">Pemeriksaan integritas tipe data, sanitasi format angka Indonesia, dan standarisasi toponimi 75 Kalurahan &amp; 17 Kapanewon.</span>
        </div>
        <div class="stepper-card">
          <span class="stepper-badge">Stage 3</span>
          <span class="stepper-name">Integrasi Data</span>
          <span class="stepper-desc">Penyusunan relasi bridge penyesuaian multi-sektor risiko mikro, curah hujan, dan luasan permukiman tanpa pemaksaan agregasi.</span>
        </div>
        <div class="stepper-card">
          <span class="stepper-badge">Stage 4</span>
          <span class="stepper-name">Analisis EDA</span>
          <span class="stepper-desc">Eksplorasi deskriptif statistik, deteksi outlier, evaluasi skewness sebaran TRISK, dan pemetaan tren deret waktu tahunan.</span>
        </div>
        <div class="stepper-card">
          <span class="stepper-badge">Stage 5</span>
          <span class="stepper-name">Insight &amp; Analitik</span>
          <span class="stepper-desc">Kalkulasi metrik agregasi kabupaten, korelasi non-parametrik Spearman, dan formulasi narasi analitis otomatis non-kausal.</span>
        </div>
        <div class="stepper-card">
          <span class="stepper-badge">Stage 6</span>
          <span class="stepper-name">Quality Gate Spasial</span>
          <span class="stepper-desc">Verifikasi CRS EPSG:4326, validasi bounding box wilayah, eliminasi pemotongan geometri via WFS, dan penegasan boundary metodologis.</span>
        </div>
        <div class="stepper-card" style="border-color: var(--blue-600)">
          <span class="stepper-badge" style="color: var(--blue-600)">Stage 7</span>
          <span class="stepper-name">Dashboard Eksekutif</span>
          <span class="stepper-desc">Penyajian platform visualisasi terpadu Diskominfo Bantul dengan antarmuka interaktif, filter global, peta Leaflet, dan grafik analitis.</span>
        </div>
      </div>
    </article>

    <!-- 4. Status Validasi & Quality Gate Berjenjang -->
    <article class="card-container">
      <span class="panel-title"><CheckCircle2 :size="15" /><span>Pemisahan Dimensi Validasi &amp; Quality Gate (Stage 6–7)</span></span>
      <div class="status-summary-grid" style="margin-top: 14px;">
        <div class="status-item-card">
          <div class="status-card-header">
            <strong class="status-card-title">Dimensi 1: Integritas Skema &amp; Tipe Data</strong>
            <span class="badge-status-pill badge-status-validated">LULUS SKEMA</span>
          </div>
          <p class="status-card-desc">Seluruh kolom kunci (kode wilayah, toponimi, skor indeks, stasiun, nilai curah hujan mm) lulus validasi tipe data numerik dan uji null-check pada struktur payload.</p>
        </div>

        <div class="status-item-card">
          <div class="status-card-header">
            <strong class="status-card-title">Dimensi 2: Normalisasi Toponimi Wilayah</strong>
            <span class="badge-status-pill badge-status-standardized">TERSTANDARISASI</span>
          </div>
          <p class="status-card-desc">75 Kalurahan dan 17 Kapanewon berhasil diselaraskan penamaannya tanpa ambiguitas ejaan (termasuk harmonisasi standar BPS, Kemendagri, dan Pemkab Bantul).</p>
        </div>

        <div class="status-item-card">
          <div class="status-card-header">
            <strong class="status-card-title">Dimensi 3: Verifikasi Sistem Koordinat (CRS)</strong>
            <span class="badge-status-pill badge-status-primary">EPSG:4326 TERVERIFIKASI</span>
          </div>
          <p class="status-card-desc">Koordinat WFS stasiun hujan dan poligon batas kalurahan terverifikasi dalam datum WGS 84 derajat desimal, menjamin overlay peta Leaflet presisi tanpa pergeseran letak.</p>
        </div>

        <div class="status-item-card">
          <div class="status-card-header">
            <strong class="status-card-title">Dimensi 4: Integritas Geometri Spasial</strong>
            <span class="badge-status-pill badge-status-primary">100% UTUH (0 TERPOTONG)</span>
          </div>
          <p class="status-card-desc">75 dari 75 poligon Kalurahan dan 17 Kapanewon tervalidasi utuh langsung melalui API WFS GeoServer, menuntaskan limitasi 32.767 karakter berkas spreadsheet lama.</p>
        </div>

        <div class="status-item-card">
          <div class="status-card-header">
            <strong class="status-card-title">Dimensi 5: Kelengkapan Deret Waktu &amp; 2024</strong>
            <span class="badge-status-pill badge-status-partial">TERDOKUMENTASI PARSIAL</span>
          </div>
          <p class="status-card-desc">Tren resmi dikunci pada 2020–2023 (100% lengkap 75 Kalurahan). Tahun 2024 diklasifikasikan sebagai data berjalan (13/17 Kapanewon) dan tidak dicampur ke tren historis.</p>
        </div>

        <div class="status-item-card">
          <div class="status-card-header">
            <strong class="status-card-title">Dimensi 6: Batasan Metodologis &amp; Guards</strong>
            <span class="badge-status-pill badge-status-bridge">GUARD AKTIF</span>
          </div>
          <p class="status-card-desc">Sistem secara tegas mematuhi aturan tata kelola data: Non-Prediktif (tanpa sensor hidrometri realtime), Non-TOPSIS (tanpa bobot komposit sintetis), dan Non-Kausatif.</p>
        </div>
      </div>
    </article>

    <!-- 5. Informasi CRS, Kualitas Geometri, Glosarium & Batasan Sistem -->
    <article class="card-container">
      <span class="panel-title"><HelpCircle :size="15" /><span>Glosarium Istilah Teknis &amp; Informasi Batasan Sistem</span></span>
      <div class="glossary-grid" style="margin-top: 14px;">
        <div class="glossary-card">
          <span class="glossary-term">QC_ONLY (Quality Control Only)</span>
          <p class="glossary-meaning">
            Data atribut 249 zona mikro risiko banjir tervalidasi utuh dan dipetakan sebagai unit kontrol kualitas analitik mikro, namun tidak menggantikan batas peta administrasi resmi Kalurahan/Kapanewon.
          </p>
        </div>
        <div class="glossary-card">
          <span class="glossary-term">CRS (Coordinate Reference System)</span>
          <p class="glossary-meaning">
            Sistem acuan matematika yang memproyeksikan permukaan bumi ke koordinat peta. Memastikan CRS EPSG:4326 terkonfirmasi menjamin layer antar-OPD dapat di-overlay secara akurat di atas peta dasar (basemap) tanpa distorsi spasial.
          </p>
        </div>
        <div class="glossary-card">
          <span class="glossary-term">EPSG:4326 (WGS 84)</span>
          <p class="glossary-meaning">
            Standar koordinat bumi berbasis derajat lintang dan bujur yang dipakai secara internasional oleh teknologi GPS, GeoServer Geoportal Bantul, dan mesin visualisasi Leaflet.
          </p>
        </div>
        <div class="glossary-card">
          <span class="glossary-term">Geometri Terpotong (Source Truncated)</span>
          <p class="glossary-meaning">
            Keterbatasan teknis format spreadsheet lama (Excel BI/97-2003) yang membatasi teks poligon maksimal 32.767 karakter sehingga 15 kalurahan terpotong di file sumber aslinya. Pada dashboard saat ini, kendala tersebut telah teratasi 100% (0 geometri terpotong) melalui integrasi WFS GeoServer GeoJSON.
          </p>
        </div>
      </div>
    </article>
  </template>

  <!-- =====================================================================
       HALAMAN 7: TENTANG (ABOUT)
       ===================================================================== -->
  <template v-if="activeView === 'quality' || activeView === 'about'">
    <PageHero
      eyebrow="TENTANG INISIATIF"
      title="Bantul Flood Intelligence"
      description="Portal analitik data terpadu risiko banjir, curah hujan, dan keterpaparan permukiman Pemerintah Kabupaten Bantul yang diselenggarakan oleh Dinas Komunikasi dan Informatika."
      :metrics="heroMetricsAbout"
      :wallpaper-url="wallpaperUrl"
    />

    <div class="two-col-grid">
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
              <p>Menganalisis deret waktu 2021–2025 dari 22 pos observasi Satu Data Bantul (9 stasiun berkoordinat spasial) untuk mengidentifikasi bulan puncak monsun (Januari) serta anomali fluktuasi tahunan.</p>
            </div>
          </div>
          <div class="limitation-item">
            <span class="limitation-idx">03</span>
            <div class="limitation-text">
              <strong>Berapa Luas Kawasan Permukiman Warga yang Terpapar?</strong>
              <p>Menyajikan luasan kawasan permukiman di zona rawan banjir beserta tren perubahannya pada periode resmi 2020–2023 di 75 Kalurahan (didukung pemantauan status data berjalan 2024).</p>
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
                Pada kondisi ketersediaan data saat ini: (1) data curah hujan tahun <strong>2026 belum tersedia</strong>; (2) data permukiman <strong>2024 baru mencakup 13 dari 17 Kapanewon</strong>, sementara 4 Kapanewon masih menunggu survei (<strong>Dlingo, Piyungan, Pleret, dan Sedayu</strong>); (3) data risiko banjir tidak memiliki dimensi tahun (statis); (4) hanya <strong>9 dari 22 indikator API</strong> curah hujan yang memiliki titik spasial WFS, dan interpolasi <strong>IDW 2025 menggunakan 8 stasiun valid</strong>; serta (5) saat ini <strong>belum tersedia</strong> data <strong>DEM/elevasi</strong>, <strong>data genangan banjir aktual historis</strong>, <strong>jaringan sungai terintegrasi</strong>, dan <strong>telemetri debit sungai</strong>.
              </p>
            </div>
          </div>
        </div>
      </article>
    </div>

    <!-- Diagram Alur Data Spasial -->
    <article class="card-container">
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
