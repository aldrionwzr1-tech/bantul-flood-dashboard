<?php

return [
    'analysis_root' => env('BANTUL_ANALYSIS_ROOT', base_path('../../')),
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
    'satu_data_timeout' => (int) env('BANTUL_SATU_DATA_TIMEOUT', 30),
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