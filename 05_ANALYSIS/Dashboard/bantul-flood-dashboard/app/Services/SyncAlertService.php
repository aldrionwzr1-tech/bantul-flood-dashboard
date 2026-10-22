<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * SyncAlertService — Layanan notifikasi kegagalan sinkronisasi Satu Data.
 *
 * Mendukung dua channel: Telegram Bot dan Slack/Generic Webhook.
 * Konfigurasi via variabel environment (tidak ada hardcode secret).
 */
class SyncAlertService
{
    /**
     * Kirim notifikasi kegagalan sinkronisasi ke semua channel yang dikonfigurasi.
     *
     * @param  array{
     *   timestamp: string,
     *   status: string,
     *   total_indicators: int,
     *   synced_count: int,
     *   failed_count: int,
     *   duration_sec: float,
     *   details: array<int, array{id_data: string, kelompok: string, status: string, http_status: int|null, message: string}>
     * } $report Laporan hasil sinkronisasi dari RainfallDataService::syncFromApi()
     */
    public function sendFailureAlert(array $report): void
    {
        $message = $this->buildAlertMessage($report);

        $sentAny = false;

        if ($this->isTelegramConfigured()) {
            $sentAny = $this->sendTelegram($message) || $sentAny;
        }

        if ($this->isWebhookConfigured()) {
            $sentAny = $this->sendWebhook($message, $report) || $sentAny;
        }

        if (! $sentAny) {
            // Tidak ada channel eksternal dikonfigurasi — log sebagai fallback
            Log::channel('satu_data_sync')->warning(
                'Alert kegagalan sinkronisasi tidak dapat dikirim: tidak ada channel notifikasi yang dikonfigurasi. '.
                "failed_count={$report['failed_count']}/{$report['total_indicators']}"
            );
        }
    }

    /**
     * Susun teks pesan alert yang ringkas dan informatif.
     */
    public function buildAlertMessage(array $report): string
    {
        $failedCount   = $report['failed_count']   ?? 0;
        $totalCount    = $report['total_indicators'] ?? 22;
        $syncedCount   = $report['synced_count']   ?? 0;
        $durationSec   = $report['duration_sec']   ?? 0;
        $timestamp     = $report['timestamp']       ?? now()->toIso8601String();
        $statusLabel   = $report['status']          ?? 'UNKNOWN';

        // Kumpulkan endpoint yang gagal (maks 5 baris)
        $failedDetails = array_filter(
            $report['details'] ?? [],
            fn (array $d) => ($d['status'] ?? '') !== 'SUCCESS'
        );
        $failedLines = array_slice(array_values($failedDetails), 0, 5);
        $failedListText = '';
        foreach ($failedLines as $item) {
            $http = $item['http_status'] ? "HTTP {$item['http_status']}" : 'timeout/error';
            $failedListText .= "\n  • [{$item['id_data']}] {$item['kelompok']} — {$http}";
        }
        if (count($failedDetails) > 5) {
            $remaining = count($failedDetails) - 5;
            $failedListText .= "\n  • ... dan {$remaining} endpoint lainnya";
        }

        return implode("\n", [
            '🚨 [Bantul Flood Intelligence] Peringatan Sinkronisasi API',
            '═════════════════════════════════════',
            "📅 Waktu   : {$timestamp}",
            "📊 Status  : {$statusLabel}",
            "✅ Berhasil: {$syncedCount} / {$totalCount} endpoint",
            "❌ Gagal   : {$failedCount} / {$totalCount} endpoint",
            "⏱ Durasi  : {$durationSec} detik",
            '',
            '📋 Endpoint gagal (snapshot lokal dipertahankan):',
            $failedListText ?: '  (tidak ada detail)',
            '',
            '🛡 Sistem mempertahankan data snapshot lokal secara aman.',
            'ℹ Sumber API: data.bantulkab.go.id',
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // TELEGRAM
    // ─────────────────────────────────────────────────────────────────────────

    protected function isTelegramConfigured(): bool
    {
        return ! empty(config('bantul.alert_telegram_bot_token'))
            && ! empty(config('bantul.alert_telegram_chat_id'));
    }

    protected function sendTelegram(string $message): bool
    {
        $token  = (string) config('bantul.alert_telegram_bot_token');
        $chatId = (string) config('bantul.alert_telegram_chat_id');

        try {
            $response = Http::timeout(10)
                ->post("https://api.telegram.org/bot{$token}/sendMessage", [
                    'chat_id'    => $chatId,
                    'text'       => $message,
                    'parse_mode' => 'HTML',
                ]);

            if ($response->successful()) {
                Log::channel('satu_data_sync')->info('Alert Telegram terkirim ke chat_id='.$chatId);

                return true;
            }

            Log::channel('satu_data_sync')->warning(
                'Gagal mengirim alert Telegram: HTTP '.$response->status().' — '.$response->body()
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

    protected function isWebhookConfigured(): bool
    {
        return ! empty(config('bantul.alert_webhook_url'));
    }

    protected function sendWebhook(string $message, array $report): bool
    {
        $webhookUrl = (string) config('bantul.alert_webhook_url');

        // Payload Slack-compatible (juga berfungsi untuk webhook generik)
        $payload = [
            'text'        => $message,
            'username'    => 'Bantul Flood Intelligence',
            'icon_emoji'  => ':warning:',
            'attachments' => [
                [
                    'color'  => $report['failed_count'] === $report['total_indicators'] ? 'danger' : 'warning',
                    'fields' => [
                        ['title' => 'Status',   'value' => $report['status'] ?? '-',            'short' => true],
                        ['title' => 'Berhasil', 'value' => ($report['synced_count'] ?? 0).' endpoint', 'short' => true],
                        ['title' => 'Gagal',    'value' => ($report['failed_count'] ?? 0).' endpoint', 'short' => true],
                        ['title' => 'Durasi',   'value' => ($report['duration_sec'] ?? 0).' detik',    'short' => true],
                    ],
                    'footer' => 'data.bantulkab.go.id · '.($report['timestamp'] ?? ''),
                ],
            ],
        ];

        try {
            $response = Http::timeout(10)
                ->asJson()
                ->post($webhookUrl, $payload);

            if ($response->successful()) {
                Log::channel('satu_data_sync')->info('Alert Webhook terkirim ke '.parse_url($webhookUrl, PHP_URL_HOST));

                return true;
            }

            Log::channel('satu_data_sync')->warning(
                'Gagal mengirim alert Webhook: HTTP '.$response->status().' — '.substr($response->body(), 0, 200)
            );

            return false;
        } catch (Throwable $e) {
            Log::channel('satu_data_sync')->error('Exception saat mengirim alert Webhook: '.$e->getMessage());

            return false;
        }
    }
}
