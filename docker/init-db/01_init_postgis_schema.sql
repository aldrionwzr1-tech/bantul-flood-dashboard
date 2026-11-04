-- =============================================================================
-- BANTUL FLOOD INTELLIGENCE DATABASE SCHEMA (PostgreSQL + PostGIS)
-- Diskominfo Kabupaten Bantul
-- 
-- Alur Arsitektur:
-- Geoportal WFS -> API Collector -> Validation -> Standardization -> Mapping -> Database Docker -> Analytics -> Dashboard
-- =============================================================================

CREATE EXTENSION IF NOT EXISTS postgis;

-- -----------------------------------------------------------------------------
-- 1. DIMENSION: dim_kapanewon (17 Kapanewon Resmi Kabupaten Bantul)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS dim_kapanewon (
    kode_kapanewon VARCHAR(20) PRIMARY KEY,
    nama_kapanewon_standar VARCHAR(100) NOT NULL UNIQUE,
    nama_kapanewon_normalisasi VARCHAR(100) NOT NULL,
    luas_wilayah_ha NUMERIC(12, 4),
    geom GEOMETRY(MultiPolygon, 4326),
    source_status VARCHAR(50) NOT NULL DEFAULT 'API_PRIMARY',
    source_url TEXT NOT NULL DEFAULT 'https://geoportal.bantulkab.go.id/geoserver/ows',
    source_typename VARCHAR(150) NOT NULL DEFAULT 'statistik:stk_Luas_wlyh_kbptn_bantul_mnrt_kapanewon',
    ingestion_timestamp TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_dim_kapanewon_geom ON dim_kapanewon USING GIST (geom);
CREATE INDEX IF NOT EXISTS idx_dim_kapanewon_norm ON dim_kapanewon (nama_kapanewon_normalisasi);

-- -----------------------------------------------------------------------------
-- 2. DIMENSION: dim_kalurahan (75 Kalurahan Resmi Kabupaten Bantul)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS dim_kalurahan (
    kode_kalurahan VARCHAR(20) PRIMARY KEY,
    kode_kapanewon VARCHAR(20) NOT NULL REFERENCES dim_kapanewon(kode_kapanewon) ON UPDATE CASCADE ON DELETE RESTRICT,
    nama_kalurahan_standar VARCHAR(100) NOT NULL UNIQUE,
    nama_kalurahan_normalisasi VARCHAR(100) NOT NULL,
    luas_wilayah_ha NUMERIC(12, 4),
    geom GEOMETRY(MultiPolygon, 4326),
    source_status VARCHAR(50) NOT NULL DEFAULT 'API_PRIMARY',
    source_url TEXT NOT NULL DEFAULT 'https://geoportal.bantulkab.go.id/geoserver/ows',
    source_typename VARCHAR(150) NOT NULL DEFAULT 'statistik:stk_Luas_wlyh_kbptn_bantul_mnrt_kalurahan',
    ingestion_timestamp TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_dim_kalurahan_geom ON dim_kalurahan USING GIST (geom);
CREATE INDEX IF NOT EXISTS idx_dim_kalurahan_kapanewon ON dim_kalurahan (kode_kapanewon);
CREATE INDEX IF NOT EXISTS idx_dim_kalurahan_norm ON dim_kalurahan (nama_kalurahan_normalisasi);

-- -----------------------------------------------------------------------------
-- 3. DIMENSION: dim_stasiun (Stasiun & Pos Pemantau Curah Hujan)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS dim_stasiun (
    station_id SERIAL PRIMARY KEY,
    nama_stasiun_standar VARCHAR(100) NOT NULL UNIQUE,
    nama_stasiun_normalisasi VARCHAR(100) NOT NULL,
    nama_stasiun_asli VARCHAR(150),
    latitude NUMERIC(10, 7),
    longitude NUMERIC(10, 7),
    geom GEOMETRY(Point, 4326),
    elevasi_m NUMERIC(8, 2),
    srs_id VARCHAR(50) NOT NULL DEFAULT 'EPSG:4326',
    source_status VARCHAR(50) NOT NULL DEFAULT 'API_PRIMARY',
    source_url TEXT NOT NULL DEFAULT 'https://geoportal.bantulkab.go.id/geoserver/ows',
    source_typename VARCHAR(150) NOT NULL DEFAULT 'geonode:poshujan_pt_5k',
    ingestion_timestamp TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_dim_stasiun_geom ON dim_stasiun USING GIST (geom);
CREATE INDEX IF NOT EXISTS idx_dim_stasiun_norm ON dim_stasiun (nama_stasiun_normalisasi);

-- -----------------------------------------------------------------------------
-- 4. FACT: fact_curah_hujan (Pencatatan Curah Hujan Bulanan & Tahunan)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS fact_curah_hujan (
    id SERIAL PRIMARY KEY,
    station_id INT REFERENCES dim_stasiun(station_id) ON UPDATE CASCADE ON DELETE SET NULL,
    nama_stasiun VARCHAR(100) NOT NULL,
    id_data VARCHAR(50),
    tahun INT NOT NULL,
    bulan INT CHECK (bulan IS NULL OR (bulan >= 1 AND bulan <= 12)),
    jenis_periode VARCHAR(20) NOT NULL CHECK (jenis_periode IN ('BULANAN', 'TAHUNAN')),
    curah_hujan_mm NUMERIC(10, 2),
    value_raw VARCHAR(50),
    status_data VARCHAR(50),
    kategori_value VARCHAR(50),
    status_standardisasi VARCHAR(50),
    source_status VARCHAR(50) NOT NULL DEFAULT 'API_PRIMARY',
    source_url TEXT NOT NULL DEFAULT 'https://data.bantulkab.go.id',
    source_typename VARCHAR(150) NOT NULL DEFAULT 'satu_data:curah_hujan_bulanan',
    ingestion_timestamp TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_fact_curah_hujan UNIQUE NULLS NOT DISTINCT (nama_stasiun, tahun, bulan, jenis_periode)
);

CREATE INDEX IF NOT EXISTS idx_fact_curah_hujan_station ON fact_curah_hujan (station_id);
CREATE INDEX IF NOT EXISTS idx_fact_curah_hujan_waktu ON fact_curah_hujan (tahun, bulan);
CREATE INDEX IF NOT EXISTS idx_fact_curah_hujan_periode ON fact_curah_hujan (tahun, jenis_periode);

-- -----------------------------------------------------------------------------
-- 5. FACT: fact_risiko_banjir
-- GRAIN DATASET: 1 baris = 1 poligon zona risiko banjir (risk_record_id), total 249 record.
-- PENTING: Dilarang mendeduplikasi data risiko berdasarkan nama desa/kalurahan!
-- Dalam 1 kalurahan dapat terdapat beberapa zona risiko poligon dengan tingkat risiko berbeda.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS fact_risiko_banjir (
    id SERIAL PRIMARY KEY,
    risk_record_id VARCHAR(50) NOT NULL UNIQUE,
    feature_id VARCHAR(100),
    kode_kalurahan VARCHAR(20) NOT NULL REFERENCES dim_kalurahan(kode_kalurahan) ON UPDATE CASCADE ON DELETE RESTRICT,
    kode_kapanewon VARCHAR(20) NOT NULL REFERENCES dim_kapanewon(kode_kapanewon) ON UPDATE CASCADE ON DELETE RESTRICT,
    desa_asli VARCHAR(100),
    kecamatan_asli VARCHAR(100),
    nama_kalurahan_standar VARCHAR(100) NOT NULL,
    nama_kapanewon_standar VARCHAR(100) NOT NULL,
    trisk INT NOT NULL,
    skor_trisk INT NOT NULL CHECK (skor_trisk IN (1, 2, 3)),
    kategori_risiko VARCHAR(50) NOT NULL CHECK (kategori_risiko IN ('Rendah', 'Sedang', 'Tinggi')),
    tkap INT,
    skor_tkap INT,
    ipt NUMERIC(10, 3),
    skor_ipt INT,
    ta_ban INT,
    skorta_ban INT,
    iker_ban INT,
    skoriker INT,
    luas_ha NUMERIC(14, 4),
    geom GEOMETRY(MultiPolygon, 4326),
    source_status VARCHAR(50) NOT NULL DEFAULT 'API_PRIMARY',
    source_url TEXT NOT NULL DEFAULT 'https://geoportal.bantulkab.go.id/geoserver/ows',
    source_typename VARCHAR(150) NOT NULL DEFAULT 'geonode:trisk_banjir',
    ingestion_timestamp TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_fact_risiko_geom ON fact_risiko_banjir USING GIST (geom);
CREATE INDEX IF NOT EXISTS idx_fact_risiko_kalurahan ON fact_risiko_banjir (kode_kalurahan);
CREATE INDEX IF NOT EXISTS idx_fact_risiko_kapanewon ON fact_risiko_banjir (kode_kapanewon);
CREATE INDEX IF NOT EXISTS idx_fact_risiko_skor ON fact_risiko_banjir (skor_trisk);
CREATE INDEX IF NOT EXISTS idx_fact_risiko_kategori ON fact_risiko_banjir (kategori_risiko);

-- -----------------------------------------------------------------------------
-- 6. FACT: fact_permukiman_rawan
-- GRAIN DATASET: 1 baris = 1 unit wilayah x tahun
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS fact_permukiman_rawan (
    id SERIAL PRIMARY KEY,
    kode_kalurahan VARCHAR(20) REFERENCES dim_kalurahan(kode_kalurahan) ON UPDATE CASCADE ON DELETE SET NULL,
    kode_kapanewon VARCHAR(20) REFERENCES dim_kapanewon(kode_kapanewon) ON UPDATE CASCADE ON DELETE SET NULL,
    nama_wilayah_asli VARCHAR(100),
    nama_wilayah_standar VARCHAR(100) NOT NULL,
    level_wilayah VARCHAR(20) NOT NULL CHECK (level_wilayah IN ('KALURAHAN', 'KAPANEWON')),
    tahun INT NOT NULL,
    luas_permukiman_rawan_ha NUMERIC(12, 4) NOT NULL,
    fcode VARCHAR(50),
    objectid INT,
    srs_id VARCHAR(50) DEFAULT 'SRGI 2013',
    source_status VARCHAR(50) NOT NULL DEFAULT 'API_PRIMARY',
    source_url TEXT NOT NULL DEFAULT 'https://geoportal.bantulkab.go.id/geoserver/ows',
    source_typename VARCHAR(150) NOT NULL,
    ingestion_timestamp TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_fact_permukiman_rawan UNIQUE (nama_wilayah_standar, level_wilayah, tahun)
);

CREATE INDEX IF NOT EXISTS idx_fact_permukiman_wilayah_tahun ON fact_permukiman_rawan (nama_wilayah_standar, tahun);
CREATE INDEX IF NOT EXISTS idx_fact_permukiman_kalurahan ON fact_permukiman_rawan (kode_kalurahan);
CREATE INDEX IF NOT EXISTS idx_fact_permukiman_kapanewon ON fact_permukiman_rawan (kode_kapanewon);
CREATE INDEX IF NOT EXISTS idx_fact_permukiman_level_tahun ON fact_permukiman_rawan (level_wilayah, tahun);

-- -----------------------------------------------------------------------------
-- 7. AUDIT & LOGGING: api_ingestion_log
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS api_ingestion_log (
    id SERIAL PRIMARY KEY,
    dataset_name VARCHAR(100) NOT NULL,
    source_type VARCHAR(50) NOT NULL CHECK (source_type IN ('WFS', 'REST_API', 'FALLBACK_EXCEL', 'VALIDATION_ONLY')),
    source_url TEXT NOT NULL,
    typename VARCHAR(150),
    http_status INT,
    records_received INT,
    records_inserted INT,
    execution_duration_sec NUMERIC(8, 3),
    source_status VARCHAR(50) NOT NULL CHECK (source_status IN ('API_PRIMARY', 'FALLBACK_EXCEL', 'VALIDATION_ONLY', 'FAILED')),
    is_valid_geojson BOOLEAN,
    is_valid_schema BOOLEAN,
    detected_crs VARCHAR(50),
    error_message TEXT,
    notes TEXT,
    ingestion_timestamp TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_api_log_dataset ON api_ingestion_log (dataset_name);
CREATE INDEX IF NOT EXISTS idx_api_log_status ON api_ingestion_log (source_status);
CREATE INDEX IF NOT EXISTS idx_api_log_timestamp ON api_ingestion_log (ingestion_timestamp);

-- -----------------------------------------------------------------------------
-- 8. AUDIT & LOGGING: data_quality_log
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS data_quality_log (
    id SERIAL PRIMARY KEY,
    stage_name VARCHAR(50) NOT NULL,
    table_name VARCHAR(100) NOT NULL,
    rule_name VARCHAR(150) NOT NULL,
    total_records INT NOT NULL,
    passed_records INT NOT NULL,
    failed_records INT NOT NULL,
    quality_status VARCHAR(20) NOT NULL CHECK (quality_status IN ('PASS', 'WARNING', 'FAIL')),
    details_json JSONB,
    logged_at TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_dq_log_table ON data_quality_log (table_name);
CREATE INDEX IF NOT EXISTS idx_dq_log_status ON data_quality_log (quality_status);
CREATE INDEX IF NOT EXISTS idx_dq_log_logged_at ON data_quality_log (logged_at);

-- -----------------------------------------------------------------------------
-- 9. FACT: fact_curah_hujan_interpolasi (Estimasi Spasial IDW Kalurahan & Kapanewon)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS fact_curah_hujan_interpolasi (
    id BIGSERIAL PRIMARY KEY,
    tingkat_wilayah VARCHAR(20) NOT NULL CHECK (tingkat_wilayah IN ('KALURAHAN', 'KAPANEWON')),
    wilayah VARCHAR(100) NOT NULL,
    kecamatan VARCHAR(100),
    tahun INT NOT NULL,
    curah_hujan_estimasi_mm NUMERIC(10, 2) NOT NULL,
    jarak_stasiun_terdekat_km NUMERIC(8, 2),
    jumlah_lokasi_stasiun INT DEFAULT 9,
    metode_estimasi VARCHAR(100) DEFAULT 'IDW_POWER_2_TITIK_REPRESENTATIF',
    metode_geometri_wilayah VARCHAR(150),
    status_estimasi VARCHAR(100) DEFAULT 'ESTIMASI_SPASIAL_TIDAK_RESMI',
    disclaimer TEXT,
    generated_at TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_fact_interpolasi_wilayah_tahun UNIQUE (wilayah, tingkat_wilayah, tahun)
);

CREATE INDEX IF NOT EXISTS idx_fact_interpolasi_wilayah ON fact_curah_hujan_interpolasi (wilayah, tingkat_wilayah);
CREATE INDEX IF NOT EXISTS idx_fact_interpolasi_tahun ON fact_curah_hujan_interpolasi (tahun);

-- -----------------------------------------------------------------------------
-- 10. AUDIT: data_quality_monitoring (Riwayat Komparasi & Anomali Snapshot)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS data_quality_monitoring (
    id BIGSERIAL PRIMARY KEY,
    id_data VARCHAR(50) NOT NULL,
    timestamp TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
    record_count_new INT NOT NULL,
    record_count_old INT NOT NULL,
    record_count_delta INT NOT NULL,
    record_count_delta_pct NUMERIC(6, 2) NOT NULL,
    missing_value_count_new INT NOT NULL,
    missing_value_count_old INT NOT NULL,
    years_new INT[],
    years_old INT[],
    schema_changed BOOLEAN NOT NULL DEFAULT FALSE,
    anomaly_detected BOOLEAN NOT NULL DEFAULT FALSE,
    anomalies JSONB,
    warnings JSONB
);

CREATE INDEX IF NOT EXISTS idx_dq_monitoring_id_data ON data_quality_monitoring (id_data);
CREATE INDEX IF NOT EXISTS idx_dq_monitoring_timestamp ON data_quality_monitoring (timestamp);
