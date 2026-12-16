<?php

return [
    'analysis_root' => env('BANTUL_ANALYSIS_ROOT', base_path('../../')),
    'geospatial_fallback_dir' => env('BANTUL_GEOSPATIAL_FALLBACK_DIR', resource_path('data/geospatial')),
    'manual_update_token' => env('BANTUL_MANUAL_UPDATE_TOKEN', ''),
    'portal_rainfall_url' => env('BANTUL_PORTAL_RAINFALL_URL', 'https://data.bantulkab.go.id/search/detail'),
    'portal_rainfall_enabled' => (bool) env('BANTUL_PORTAL_RAINFALL_ENABLED', false),
    'portal_rainfall_timeout' => (int) env('BANTUL_PORTAL_RAINFALL_TIMEOUT', 30),
    'portal_rainfall_retry' => (int) env('BANTUL_PORTAL_RAINFALL_RETRY', 2),
    'portal_rainfall_delay_ms' => (int) env('BANTUL_PORTAL_RAINFALL_DELAY_MS', 750),
    'geoserver_wfs_risk_url' => env(
        'GEOSERVER_WFS_RISK_URL',
        'https://geoportal.bantulkab.go.id/geoserver/ows?service=WFS&version=1.0.0&request=GetFeature&typeName=geonode:trisk_banjir&outputFormat=application/json'
    ),
    'geoserver_wfs_settlement_kalurahan_url' => env(
        'GEOSERVER_WFS_SETTLEMENT_KALURAHAN_URL',
        'https://geoportal.bantulkab.go.id/geoserver/statistik/ows?service=WFS&version=1.0.0&request=GetFeature&typeName=stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kalurahan&outputFormat=application/json'
    ),
    'geoserver_wfs_settlement_kapanewon_url' => env(
        'GEOSERVER_WFS_SETTLEMENT_KAPANEWON_URL',
        'https://geoportal.bantulkab.go.id/geoserver/statistik/ows?service=WFS&version=1.0.0&request=GetFeature&typeName=stk_Luas_kwsn_permukiman_rwn_bnjr_mnrt_kapanewon&outputFormat=application/json'
    ),
    'geoserver_wfs_stations_url' => env(
        'GEOSERVER_WFS_STATIONS_URL',
        'https://geoportal.bantulkab.go.id/geoserver/ows?outputFormat=json&request=GetFeature&service=WFS&srs=EPSG%3A4326&srsName=EPSG%3A4326&typename=geonode%3Aposhujan_pt_5k&version=1.0.0'
    ),
    'wfs_timeout' => (int) env('BANTUL_WFS_TIMEOUT', 30),
    'wfs_cache_ttl' => (int) env('BANTUL_WFS_CACHE_TTL', 3600),
    'satu_data_base_url' => env('BANTUL_SATU_DATA_BASE_URL', 'https://data.bantulkab.go.id/api/indikator'),
    'satu_data_timeout' => (int) env('BANTUL_SATU_DATA_TIMEOUT', 10),
    'satu_data_verify_ssl' => (bool) env('BANTUL_SATU_DATA_VERIFY_SSL', false),
    'rainfall_json_dir' => env('BANTUL_RAINFALL_JSON_DIR', storage_path('app/rainfall_api_json')),
    'rainfall_indicators' => [
        'Stasiun Pemantau' => [
            'instansi_code' => '10300',
            'id_data' => [
                '1.03.0008', '1.03.0009', '1.03.0010', '1.03.0011', '1.03.0012',
                '1.03.0013', '1.03.0014', '1.03.0015', '1.03.0016', '1.03.0017',
                '1.03.0018', '1.03.0019', '1.03.0020',
            ],
        ],
        'Pos Hujan BPP' => [
            'instansi_code' => '20243',
            'id_data' => [
                '9.29.0002', '9.29.0003', '9.29.0004', '9.29.0005', '9.29.0006',
                '9.29.0007', '9.29.0008', '9.29.0009', '9.29.0010',
            ],
        ],
    ],
    'rainfall_indicator_registry' => [
        // 13 Indikator Stasiun Pemantau (DPUPKP - instansi_code: 10300)
        '1.03.0008' => [
            'id_data' => '1.03.0008',
            'kelompok' => 'Stasiun Pemantau',
            'instansi_code' => '10300',
            'nama_stasiun' => 'Ringinharjo',
            'kapanewon' => 'Bantul',
            'is_spatial_station' => false,
            'spatial_station_name' => null,
        ],
        '1.03.0009' => [
            'id_data' => '1.03.0009',
            'kelompok' => 'Stasiun Pemantau',
            'instansi_code' => '10300',
            'nama_stasiun' => 'Nyemengan',
            'kapanewon' => 'Kasihan',
            'is_spatial_station' => true,
            'spatial_station_name' => 'Stasiun Nyemengan',
        ],
        '1.03.0010' => [
            'id_data' => '1.03.0010',
            'kelompok' => 'Stasiun Pemantau',
            'instansi_code' => '10300',
            'nama_stasiun' => 'Gandok',
            'kapanewon' => 'Sewon',
            'is_spatial_station' => true,
            'spatial_station_name' => 'Stasiun Gandok',
        ],
        '1.03.0011' => [
            'id_data' => '1.03.0011',
            'kelompok' => 'Stasiun Pemantau',
            'instansi_code' => '10300',
            'nama_stasiun' => 'Kota Gede',
            'kapanewon' => null,
            'is_spatial_station' => true,
            'spatial_station_name' => 'Stasiun Kota Gede',
        ],
        '1.03.0012' => [
            'id_data' => '1.03.0012',
            'kelompok' => 'Stasiun Pemantau',
            'instansi_code' => '10300',
            'nama_stasiun' => 'Pundong',
            'kapanewon' => 'Pundong',
            'is_spatial_station' => true,
            'spatial_station_name' => 'Stasiun Pundong',
        ],
        '1.03.0013' => [
            'id_data' => '1.03.0013',
            'kelompok' => 'Stasiun Pemantau',
            'instansi_code' => '10300',
            'nama_stasiun' => 'Barongan',
            'kapanewon' => 'Jetis',
            'is_spatial_station' => true,
            'spatial_station_name' => 'Stasiun Barongan',
        ],
        '1.03.0014' => [
            'id_data' => '1.03.0014',
            'kelompok' => 'Stasiun Pemantau',
            'instansi_code' => '10300',
            'nama_stasiun' => 'Ngetal',
            'kapanewon' => null,
            'is_spatial_station' => false,
            'spatial_station_name' => null,
        ],
        '1.03.0015' => [
            'id_data' => '1.03.0015',
            'kelompok' => 'Stasiun Pemantau',
            'instansi_code' => '10300',
            'nama_stasiun' => 'Gedongan',
            'kapanewon' => 'Pandak',
            'is_spatial_station' => true,
            'spatial_station_name' => 'Stasiun Gedongan',
        ],
        '1.03.0016' => [
            'id_data' => '1.03.0016',
            'kelompok' => 'Stasiun Pemantau',
            'instansi_code' => '10300',
            'nama_stasiun' => 'Piyungan',
            'kapanewon' => 'Piyungan',
            'is_spatial_station' => true,
            'spatial_station_name' => 'Stasiun Piyungan',
        ],
        '1.03.0017' => [
            'id_data' => '1.03.0017',
            'kelompok' => 'Stasiun Pemantau',
            'instansi_code' => '10300',
            'nama_stasiun' => 'Sedayu',
            'kapanewon' => 'Sedayu',
            'is_spatial_station' => true,
            'spatial_station_name' => 'Stasiun Sedayu',
        ],
        '1.03.0018' => [
            'id_data' => '1.03.0018',
            'kelompok' => 'Stasiun Pemantau',
            'instansi_code' => '10300',
            'nama_stasiun' => 'Ngestiharjo',
            'kapanewon' => 'Kasihan',
            'is_spatial_station' => false,
            'spatial_station_name' => null,
        ],
        '1.03.0019' => [
            'id_data' => '1.03.0019',
            'kelompok' => 'Stasiun Pemantau',
            'instansi_code' => '10300',
            'nama_stasiun' => 'Dlingo',
            'kapanewon' => 'Dlingo',
            'is_spatial_station' => true,
            'spatial_station_name' => 'Stasiun Dlingo',
        ],
        '1.03.0020' => [
            'id_data' => '1.03.0020',
            'kelompok' => 'Stasiun Pemantau',
            'instansi_code' => '10300',
            'nama_stasiun' => 'Karangploso',
            'kapanewon' => null,
            'is_spatial_station' => false,
            'spatial_station_name' => null,
        ],

        // 9 Indikator Pos Hujan BPP (BMKG/BPP - instansi_code: 20243)
        '9.29.0002' => [
            'id_data' => '9.29.0002',
            'kelompok' => 'Pos Hujan BPP',
            'instansi_code' => '20243',
            'nama_stasiun' => 'BPP Bambanglipuro',
            'kapanewon' => 'Bambanglipuro',
            'is_spatial_station' => false,
            'spatial_station_name' => null,
        ],
        '9.29.0003' => [
            'id_data' => '9.29.0003',
            'kelompok' => 'Pos Hujan BPP',
            'instansi_code' => '20243',
            'nama_stasiun' => 'BPP Kretek',
            'kapanewon' => 'Kretek',
            'is_spatial_station' => false,
            'spatial_station_name' => null,
        ],
        '9.29.0004' => [
            'id_data' => '9.29.0004',
            'kelompok' => 'Pos Hujan BPP',
            'instansi_code' => '20243',
            'nama_stasiun' => 'BPP Pajangan',
            'kapanewon' => 'Pajangan',
            'is_spatial_station' => false,
            'spatial_station_name' => null,
        ],
        '9.29.0005' => [
            'id_data' => '9.29.0005',
            'kelompok' => 'Pos Hujan BPP',
            'instansi_code' => '20243',
            'nama_stasiun' => 'BPP Pleret',
            'kapanewon' => 'Pleret',
            'is_spatial_station' => false,
            'spatial_station_name' => null,
        ],
        '9.29.0006' => [
            'id_data' => '9.29.0006',
            'kelompok' => 'Pos Hujan BPP',
            'instansi_code' => '20243',
            'nama_stasiun' => 'BPP Sanden',
            'kapanewon' => 'Sanden',
            'is_spatial_station' => false,
            'spatial_station_name' => null,
        ],
        '9.29.0007' => [
            'id_data' => '9.29.0007',
            'kelompok' => 'Pos Hujan BPP',
            'instansi_code' => '20243',
            'nama_stasiun' => 'BPP Srandakan',
            'kapanewon' => 'Srandakan',
            'is_spatial_station' => false,
            'spatial_station_name' => null,
        ],
        '9.29.0008' => [
            'id_data' => '9.29.0008',
            'kelompok' => 'Pos Hujan BPP',
            'instansi_code' => '20243',
            'nama_stasiun' => 'BPP Sedayu',
            'kapanewon' => 'Sedayu',
            'is_spatial_station' => false,
            'spatial_station_name' => null,
        ],
        '9.29.0009' => [
            'id_data' => '9.29.0009',
            'kelompok' => 'Pos Hujan BPP',
            'instansi_code' => '20243',
            'nama_stasiun' => 'BPP Banguntapan',
            'kapanewon' => 'Banguntapan',
            'is_spatial_station' => false,
            'spatial_station_name' => null,
        ],
        '9.29.0010' => [
            'id_data' => '9.29.0010',
            'kelompok' => 'Pos Hujan BPP',
            'instansi_code' => '20243',
            'nama_stasiun' => 'BPP Bantul',
            'kapanewon' => 'Bantul',
            'is_spatial_station' => false,
            'spatial_station_name' => null,
        ],
    ],

    // ─────────────────────────────────────────────────────────────────────────
    // Konfigurasi Notifikasi Kegagalan Sinkronisasi (SyncAlertService)
    // Set variabel environment di .env — JANGAN hardcode credential di sini
    // ─────────────────────────────────────────────────────────────────────────

    // Channel 1: Telegram Bot
    'alert_telegram_bot_token' => env('BANTUL_ALERT_TELEGRAM_BOT_TOKEN', ''),
    'alert_telegram_chat_id'   => env('BANTUL_ALERT_TELEGRAM_CHAT_ID', ''),

    // Channel 2: Slack / Generic Webhook (Incoming Webhook URL)
    'alert_webhook_url'        => env('BANTUL_ALERT_WEBHOOK_URL', ''),

    // Throttling / Anti-Flood Protection (menit)
    'alert_throttle_minutes'   => (int) env('BANTUL_ALERT_THROTTLE_MINUTES', 15),

];