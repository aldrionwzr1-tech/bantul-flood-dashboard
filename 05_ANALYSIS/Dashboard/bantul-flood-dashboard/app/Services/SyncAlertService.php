<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * SyncAlertService — Layanan notifikasi pemantauan dan kegagalan sinkronisasi Satu Data.
 *
 * Mendukung dua channel: Telegram Bot dan Slack/Generic Webhook.
 * Dilengkapi dengan anti-flood protection untuk mencegah duplikasi notifikasi.
 * Konfigurasi via variabel environment (tidak ada hardcode secret).
 */
class SyncAlertService
{
    protected string $throttleFilePath;
    protected int $throttleMinutes;

    public function __construct(?string $throttleFilePath = null, ?int $throttleMinutes = null)
    {
        $this->throttleFilePath = $throttleFilePath ?? storage_path('app/alert_last_sent.json');
        $this->throttleMinutes = $throttleMinutes ?? (int) config('bantul.alert_throttle_minutes', 15);
    }

    /**
     * Kirim notifikasi kegagalan sinkronisasi ke semua channel yang dikonfigurasi.
     *
     * @param  array $report Laporan hasil sinkronisasi dari RainfallDataService::syncFromApi()
     * @param  bool  $force  Bypass anti-flood protection
     */
    public function sendFailureAlert(array $report, bool $force = false): void
    {
        if (! $force && $this->isThrottled('sync_failure')) {
            Log::channel('satu_data_sync')->info('Alert kegagalan sinkronisasi di-throttle (anti-flood aktif).');
            return;
        }

        $message = $this->buildFailureAlertMessage($report);
        $sentAny = $this->dispatchAlert($message, $report, 'DANGER');

        if (! $sentAny) {
            Log::channel('satu_data_sync')->warning(
                'Alert kegagalan sinkronisasi tidak dapat dikirim: tidak ada channel notifikasi yang dikonfigurasi. '.
                "failed_count={$report['failed_count']}/{$report['total_indicators']}"
            );
        } else {
            $this->markSent('sync_failure');
        }
    }

    /**
     * Kirim notifikasi pemulihan (sinkronisasi berhasil 100% setelah sebelumnya gagal/parsial).
     */
    public function sendRecoveryAlert(array $report, bool $force = false): void
    {
        if (! $force && $this->isThrottled('sync_recovery')) {
            return;
        }

        $timestamp = $report['timestamp'] ?? now()->toIso8601String();
        $total = $report['total_indicators'] ?? 22;
        $duration = $report['duration_sec'] ?? 0.0;

        $message = implode("\n", [
            '✅ [Bantul Flood Intelligence] Pemulihan Sinkronisasi Berhasil',
            '════════════════════════════════════════════',
            "🕒 Waktu: {$timestamp}",
            "📊 Status: SEMUA ENDPOINT BERHASIL ({$total}/{$total})",
            "⏱️ Durasi: {$duration} detik",
            '',
            '🎉 Seluruh 22 dataset curah hujan historis kini tersinkronisasi penuh dengan REST API Satu Data Bantul.',
            '🌐 Sumber API: data.bantulkab.go.id',
        ]);

        $sentAny = $this->dispatchAlert($message, $report, 'GOOD');
        if ($sentAny) {
            $this->markSent('sync_recovery');
        }
    }

    /**
     * Kirim notifikasi jika Quality Gate menolak pembaruan data atau mendeteksi anomali.
     */
    public function sendQualityGateAlert(string $idData, string $reason, bool $hasFallback, array $monitoringDiff = []): void
    {
        $throttleKey = "qg_{$idData}";
        if ($this->isThrottled($throttleKey)) {
            return;
        }

        $fallbackNote = $hasFallback
            ? '✅ Snapshot lokal valid sebelumnya tetap dipertahankan dengan aman.'
            : '⚠️ PERINGATAN: Tidak ada snapshot lokal tersedia.';

        $lines = [
            '⚠️ [Bantul Flood Intelligence] Peringatan Quality Gate Dataset',
            '════════════════════════════════════════════',
            "🆔 ID Data: {$idData}",
            "🕒 Waktu  : ".now()->toIso8601String(),
            "🛑 Alasan: {$reason}",
            '',
            $fallbackNote,
        ];

        if (! empty($monitoringDiff['anomalies'])) {
            $lines[] = '';
            $lines[] = '🔍 Catatan Anomali:';
            foreach ($monitoringDiff['anomalies'] as $anom) {
                $lines[] = " • {$anom}";
            }
        }

        $message = implode("\n", $lines);
        $fakeReport = [
            'status' => 'QUALITY_GATE_REJECTED',
            'id_data' => $idData,
            'reason' => $reason,
        ];

        $sentAny = $this->dispatchAlert($message, $fakeReport, 'WARNING');
        if ($sentAny) {
            $this->markSent($throttleKey);
        }
    }

    /**
     * Dispatch pesan notifikasi ke Telegram dan Webhook jika dikonfigurasi.
     */
    protected function dispatchAlert(string $message, array $contextReport, string $severity = 'WARNING'): bool
    {
        $sentAny = false;

        if ($this->isTelegramConfigured()) {
            $sentAny = $this->sendTelegram($message) || $sentAny;
        }

        if ($this->isWebhookConfigured()) {
            $sentAny = $this->sendWebhook($message, $contextReport, $severity) || $sentAny;
        }

        return $sentAny;
    }

    /**
     * Susun teks pesan alert kegagalan yang ringkas dan informatif.
     */
    public function buildAlertMessage(array $report): string
    {
        return $this->buildFailureAlertMessage($report);
    }

    /**
     * Susun teks pesan alert kegagalan yang ringkas dan informatif.
     */
    public function buildFailureAlertMessage(array $report): string
    {
        $failedCount = $report['failed_count'] ?? 0;
        $totalCount = $report['total_indicators'] ?? 22;
        $syncedCount = $report['synced_count'] ?? 0;
        $durationSec = $report['duration_sec'] ?? 0;
        $timestamp = $report['timestamp'] ?? now()->toIso8601String();
        $statusLabel = $report['status'] ?? 'UNKNOWN';

        $failedDetails = array_filter(
            $report['details'] ?? [],
            fn (array $d) => ($d['status'] ?? '') !== 'SUCCESS'
        );
        $failedLines = array_slice(array_values($failedDetails), 0, 5);
        $failedListText = '';
        foreach ($failedLines as $item) {
            $http = $item['http_status'] ? "HTTP {$item['http_status']}" : 'timeout/error';
            $failedListText .= "\n • [{$item['id_data']}] {$item['kelompok']} — {$http}";
        }
        if (count($failedDetails) > 5) {
            $remaining = count($failedDetails) - 5;
            $failedListText .= "\n • ... dan {$remaining} endpoint lainnya";
        }

        return implode("\n", [
            '🚨 [Bantul Flood Intelligence] Peringatan Sinkronisasi API',
            '════════════════════════════════════════════',
            "🕒 Waktu   : {$timestamp}",
            "📊 Status  : {$statusLabel}",
            "✅ Berhasil: {$syncedCount} / {$totalCount} endpoint",
            "❌ Gagal   : {$failedCount} / {$totalCount} endpoint",
            "⏱️ Durasi  : {$durationSec} detik",
            '',
            '🔻 Endpoint gagal (snapshot lokal dipertahankan):',
            $failedListText ?: '  (tidak ada detail)',
            '',
            '🛡️ Sistem mempertahankan data snapshot lokal secara aman.',
            '🌐 Sumber API: data.bantulkab.go.id',
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // ANTI-FLOOD / THROTTLING
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Cek apakah alert jenis tertentu sedang di-throttle (mencegah spamming).
     */
    protected function isThrottled(string $key): bool
    {
        if (! is_file($this->throttleFilePath)) {
            return false;
        }

        try {
            $content = @file_get_contents($this->throttleFilePath);
            if (! $content) {
                return false;
            }
            $data = json_decode($content, true);
            if (! is_array($data) || ! isset($data[$key])) {
                return false;
            }

            $lastSentTime = strtotime($data[$key]);
            if ($lastSentTime === false) {
                return false;
            }

            return (time() - $lastSentTime) < ($this->throttleMinutes * 60);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Catat waktu pengiriman alert untuk anti-flood.
     */
    protected function markSent(string $key): void
    {
        try {
            $data = [];
            if (is_file($this->throttleFilePath)) {
                $content = @file_get_contents($this->throttleFilePath);
                if ($content) {
                    $decoded = json_decode($content, true);
                    if (is_array($decoded)) {
                        $data = $decoded;
                    }
                }
            }

            $data[$key] = now()->toIso8601String();
            @file_put_contents(
                $this->throttleFilePath,
                json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
            );
        } catch (Throwable $e) {
            Log::channel('satu_data_sync')->warning('Gagal mencatat status anti-flood alert: '.$e->getMessage());
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // TELEGRAM
    // ─────────────────────────────────────────────────────────────────────────

    public function isTelegramConfigured(): bool
    {
        return ! empty(config('bantul.alert_telegram_bot_token'))
            && ! empty(config('bantul.alert_telegram_chat_id'));
    }

    public function sendTelegram(string $message): bool
    {
        $token = (string) config('bantul.alert_telegram_bot_token');
        $chatId = (string) config('bantul.alert_telegram_chat_id');

        try {
            $response = Http::timeout(10)
                ->post("https://api.telegram.org/bot{$token}/sendMessage", [
                    'chat_id'    => $chatId,
                    'text'       => $message,
                ]);

            if ($response->successful()) {
                Log::channel('satu_data_sync')->info('Alert Telegram berhasil dikirim ke saluran terdaftar.');
                return true;
            }

            Log::channel('satu_data_sync')->warning(
                'Gagal mengirim alert Telegram: HTTP '.$response->status()
            );

            return false;
        } catch (Throwable $e) {
            Log::channel('satu_data_sync')->error('Exception saat mengirim alert Telegram: '.$e->getMessage());
            return false;
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // SLACK / GENERIC WEBHOOK
    // ─────────────────────────────────────────────────────────────────────────

    public function isWebhookConfigured(): bool
    {
        return ! empty(config('bantul.alert_webhook_url'));
    }

    public function sendWebhook(string $message, array $report, string $severity = 'WARNING'): bool
    {
        $webhookUrl = (string) config('bantul.alert_webhook_url');

        $colorMap = [
            'DANGER'  => 'danger',
            'WARNING' => 'warning',
            'GOOD'    => 'good',
        ];
        $color = $colorMap[$severity] ?? 'warning';

        $payload = [
            'text'        => $message,
            'username'    => 'Bantul Flood Intelligence',
            'icon_emoji'  => ':warning:',
            'attachments' => [
                [
                    'color'  => $color,
                    'fields' => [
                        ['title' => 'Status',   'value' => $report['status'] ?? '-', 'short' => true],
                        ['title' => 'Berhasil', 'value' => ($report['synced_count'] ?? 0).' endpoint', 'short' => true],
                        ['title' => 'Gagal',    'value' => ($report['failed_count'] ?? 0).' endpoint', 'short' => true],
                        ['title' => 'Durasi',   'value' => ($report['duration_sec'] ?? 0).' detik', 'short' => true],
                    ],
                    'footer' => 'data.bantulkab.go.id • '.(now()->toIso8601String()),
                ],
            ],
        ];

        try {
            $response = Http::timeout(10)
                ->asJson()
                ->post($webhookUrl, $payload);

            if ($response->successful()) {
                $host = parse_url($webhookUrl, PHP_URL_HOST) ?? 'webhook';
                Log::channel('satu_data_sync')->info("Alert Webhook berhasil dikirim ke target ({$host}).");
                return true;
            }

            Log::channel('satu_data_sync')->warning(
                'Gagal mengirim alert Webhook: HTTP '.$response->status()
            );

            return false;
        } catch (Throwable $e) {
            Log::channel('satu_data_sync')->error('Exception saat mengirim alert Webhook: '.$e->getMessage());
            return false;
        }
    }
}
