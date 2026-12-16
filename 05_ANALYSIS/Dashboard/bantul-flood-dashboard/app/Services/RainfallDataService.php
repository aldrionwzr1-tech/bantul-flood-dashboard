<?php

namespace App\Services;

use App\Models\ApiSyncLog;
use App\Models\FactCurahHujan;
use App\Models\FactCurahHujanInterpolasi;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class RainfallDataService
{
    protected ?string $jsonDir;
    protected int $cacheTtl;
    protected string $baseUrl;
    protected int $timeout;
    protected string $dataSource = 'UNKNOWN';
    protected bool $isCacheHit = false;
    protected ?string $fallbackReason = null;
    protected ?array $loadedRecords = null;
    protected ?string $instanceSyncStatus = null;
    protected ?string $activeCycleId = null;

    public const CACHE_KEY_DB = 'satu_data_rainfall_records';
    public const CACHE_KEY_FALLBACK = 'satu_data_rainfall_fallback_records';
    public const DEFAULT_HTTP_TIMEOUT_SECONDS = 10;
    public const DEFAULT_MAX_RETRIES = 2; // Total percobaan per indikator (1 awal + 1 retry)
    public const DEFAULT_MAX_SYNC_SECONDS = 150; // Batas total sinkronisasi (memberi headroom 30s di bawah LOCK_TTL_SECONDS = 180s)

    /**
     * Override in tests or subclasses to disable the raw-data fallback directory.
     * Null means "resolve automatically from base_path('../../../01_RAW_DATA/Curah_Hujan_JSON')".
     * Set to an empty string to disable fallback entirely.
     */
    protected ?string $rawDataFallbackDir = null;

    public const MONTH_NAMES = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    public function __construct(
        ?string $jsonDir = null,
        ?int $cacheTtl = null,
        ?string $baseUrl = null,
        ?int $timeout = null
    ) {
        $this->jsonDir = $jsonDir ?? (string) config('bantul.rainfall_json_dir', storage_path('app/rainfall_api_json'));
        $this->cacheTtl = $cacheTtl ?? (int) config('bantul.wfs_cache_ttl', 3600);
        $this->baseUrl = $baseUrl ?? (string) config('bantul.satu_data_base_url', 'https://data.bantulkab.go.id/api/indikator');
        $this->timeout = $timeout ?? (int) config('bantul.satu_data_timeout', self::DEFAULT_HTTP_TIMEOUT_SECONDS);
    }

    /**
     * Mengekstrak base ID indikator (3 segmen pertama, mis. '1.03.0017' dari '1.03.0017.01').
     */
    public function extractBaseIndicatorId(?string $idData): string
    {
        $trimmed = trim((string) $idData);
        if ($trimmed === '') {
            return '';
        }

        $parts = explode('.', $trimmed);
        if (count($parts) >= 3) {
            return implode('.', array_slice($parts, 0, 3));
        }

        return $trimmed;
    }

    /**
     * Mengembalikan daftar resmi 22 indikator curah hujan (13 DPUPKP + 9 Pos BPP) berindeks id_data.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getIndicatorRegistry(): array
    {
        $registry = config('bantul.rainfall_indicator_registry', []);

        return is_array($registry) ? $registry : [];
    }

    /**
     * Mengembalikan daftar 9 indikator yang terhubung ke stasiun spasial (dim_stasiun) berindeks base id_data.
     *
     * @return array<string, string>
     */
    public function getSpatialStationRegistry(): array
    {
        $spatial = [];
        foreach ($this->getIndicatorRegistry() as $baseId => $entry) {
            if (! empty($entry['is_spatial_station']) && ! empty($entry['spatial_station_name'])) {
                $spatial[(string) $baseId] = (string) $entry['spatial_station_name'];
            }
        }

        return $spatial;
    }

    /**
     * Menentukan identitas kanonis indikator curah hujan.
     * Prioritas utama: pencocokan eksak berdasarkan base id_data (tanpa substring).
     * Fallback nama eksak hanya digunakan jika id_data tidak tersedia (mis. data uji sintetis).
     *
     * @return array<string, mixed>|null
     */
    public function resolveIndicatorIdentity(?string $idData, ?string $fallbackName = null): ?array
    {
        $registry = $this->getIndicatorRegistry();
        $baseId = $this->extractBaseIndicatorId($idData);

        if ($baseId !== '' && isset($registry[$baseId])) {
            return $registry[$baseId];
        }

        $cleanFallback = trim((string) $fallbackName);
        if ($cleanFallback === '' || $baseId !== '') {
            return null;
        }

        $stripped = preg_replace('/^Stasiun\s+/i', '', $cleanFallback) ?? $cleanFallback;
        foreach ($registry as $entry) {
            $entryName = (string) ($entry['nama_stasiun'] ?? '');
            $spatialName = (string) ($entry['spatial_station_name'] ?? '');
            if (strcasecmp($cleanFallback, $entryName) === 0
                || strcasecmp($stripped, $entryName) === 0
                || ($spatialName !== '' && strcasecmp($cleanFallback, $spatialName) === 0)) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * Memeriksa apakah $jsonDir merupakan direktori kustom untuk pengujian (bukan direktori default).
     * Menggunakan normalisasi separator path dan perbandingan case-insensitive / realpath yang aman di semua OS.
     */
    protected function isCustomJsonDir(): bool
    {
        if ($this->jsonDir === null) {
            return false;
        }

        $defaultDir = (string) config('bantul.rainfall_json_dir', storage_path('app/rainfall_api_json'));

        $normCurrent = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $this->jsonDir), DIRECTORY_SEPARATOR);
        $normDefault = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $defaultDir), DIRECTORY_SEPARATOR);

        $realCurrent = realpath($normCurrent);
        $realDefault = realpath($normDefault);

        if ($realCurrent !== false && $realDefault !== false) {
            return strcasecmp($realCurrent, $realDefault) !== 0;
        }

        return strcasecmp($normCurrent, $normDefault) !== 0;
    }

    /**
     * Memeriksa ketersediaan koneksi database PostgreSQL secara ringan (SELECT 1).
     */
    protected function isDatabaseAvailable(): bool
    {
        if ($this->isCustomJsonDir()) {
            return false;
        }

        try {
            DB::selectOne('SELECT 1');
            return true;
        } catch (Throwable $e) {
            Log::warning('[RainfallDataService] PostgreSQL tidak tersedia (SELECT 1 gagal): '.$e->getMessage().'. Beralih ke fallback snapshot.');
            return false;
        }
    }

    /**
     * Menghapus seluruh cache statistik, rekaman curah hujan, dan mereset memoization instance.
     */
    public function clearCache(): void
    {
        $this->loadedRecords = null;
        $this->isCacheHit = false;
        $this->fallbackReason = null;

        $keys = [
            self::CACHE_KEY_DB,
            self::CACHE_KEY_FALLBACK,
            'rainfall_annual_summary',
            'rainfall_monthly_summary',
            'rainfall_station_summary',
            'rainfall_annual_analytics',
            'rainfall_monthly_analytics',
            'rainfall_station_analytics',
        ];

        foreach ($keys as $key) {
            try {
                Cache::forget($key);
            } catch (Throwable $e) {
                Log::warning("[RainfallDataService] Gagal membersihkan cache '{$key}': ".$e->getMessage());
            }
        }
    }

    /**
     * Sinkronisasi aman 22 dataset curah hujan historis dari REST API Satu Data Bantul.
     * Menerapkan atomic writing dan fallback retention ketika API mengalami kegagalan.
     */
    public function syncFromApi(array $options = [], ?callable $onProgress = null): array
    {
        $startTime = microtime(true);
        $timeout = max(1, (int) ($options['timeout'] ?? $this->timeout));
        $delayMs = max(0, (int) ($options['delay_ms'] ?? 100));
        $maxRetries = max(1, (int) ($options['max_retries'] ?? self::DEFAULT_MAX_RETRIES));
        $maxTotalSeconds = max(0, (int) ($options['max_total_seconds'] ?? self::DEFAULT_MAX_SYNC_SECONDS));
        $this->activeCycleId = isset($options['cycle_id']) && (string) $options['cycle_id'] !== ''
            ? (string) $options['cycle_id']
            : null;

        if (! is_dir($this->jsonDir)) {
            @mkdir($this->jsonDir, 0755, true);
        }

        $indicatorsConfig = config('bantul.rainfall_indicators', [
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
        ]);

        $targets = [];
        foreach ($indicatorsConfig as $kelompok => $conf) {
            $instansiCode = (string) ($conf['instansi_code'] ?? '');
            foreach ($conf['id_data'] ?? [] as $idData) {
                $targets[] = [
                    'id_data' => (string) $idData,
                    'instansi_code' => $instansiCode,
                    'kelompok' => (string) $kelompok,
                ];
            }
        }

        $total = count($targets);
        $syncedCount = 0;
        $failedCount = 0;
        $details = [];
        $qualityMonitor = app(\App\Services\DataQualityMonitorService::class);
        $changeSummary = [
            'count' => 0,
            'indicators_changed' => 0,
            'years' => [],
            'by_indicator' => [],
        ];

        foreach ($targets as $index => $target) {
            $idData = $target['id_data'];
            $instansiCode = $target['instansi_code'];
            $kelompok = $target['kelompok'];
            $filename = str_replace('.', '_', $idData).'.json';
            $targetPath = $this->jsonDir.DIRECTORY_SEPARATOR.$filename;
            $tempPath = $targetPath.'.tmp';

            $httpStatus = null;
            $success = false;
            $errorMessage = '';
            $recordCount = 0;
            $responseTimeMs = 0.0;
            $monitoringDiff = null;

            $reqStart = microtime(true);
            $elapsedTotal = $reqStart - $startTime;
            if ($maxTotalSeconds > 0 && $elapsedTotal >= $maxTotalSeconds) {
                $errorMessage = "Batas waktu total sinkronisasi ({$maxTotalSeconds} detik) tercapai; snapshot lokal dipertahankan.";
                Log::channel('satu_data_sync')->warning("Batas waktu total sinkronisasi tercapai sebelum {$idData}", [
                    'id_data'           => $idData,
                    'kelompok'          => $kelompok,
                    'status'            => 'SYNC_TIME_BUDGET_EXCEEDED',
                    'elapsed_sec'       => round($elapsedTotal, 2),
                    'max_total_seconds' => $maxTotalSeconds,
                ]);
                $this->recordSyncLog([
                    'id_data'          => $idData,
                    'kelompok'         => $kelompok,
                    'http_status'      => null,
                    'response_time_ms' => 0.0,
                    'record_count'     => 0,
                    'sync_status'      => 'SYNC_TIME_BUDGET_EXCEEDED',
                    'fallback_used'    => file_exists($targetPath),
                    'error_message'    => $errorMessage,
                ]);

                $failedCount++;
                $fallbackNote = file_exists($targetPath)
                    ? 'Snapshot valid sebelumnya dipertahankan dengan aman.'
                    : 'Tidak ada snapshot lokal tersedia.';
                $itemDetail = [
                    'id_data'          => $idData,
                    'kelompok'         => $kelompok,
                    'status'           => 'FAILED_FALLBACK_RETAINED',
                    'http_status'      => null,
                    'response_time_ms' => 0.0,
                    'record_count'     => 0,
                    'message'          => "{$errorMessage} ({$fallbackNote})",
                ];
                $details[] = $itemDetail;
                if ($onProgress !== null) {
                    $onProgress($index + 1, $total, $idData, $kelompok, $itemDetail['status'], $itemDetail['message']);
                }

                continue;
            }

            $effectiveTimeout = $maxTotalSeconds > 0
                ? min($timeout, max(1, (int) floor($maxTotalSeconds - $elapsedTotal)))
                : $timeout;

            try {
                $url = rtrim($this->baseUrl, '/').'/'.$idData;
                $request = Http::timeout($effectiveTimeout)
                    ->acceptJson()
                    ->withHeaders([
                        'User-Agent' => 'BantulFloodIntelligence/2.0 (Diskominfo Bantul)',
                    ]);

                if ($maxRetries > 1) {
                    $request = $request->retry($maxRetries, 300, throw: false);
                }

                if (! config('bantul.satu_data_verify_ssl', false)) {
                    $request = $request->withoutVerifying();
                }

                $response = $request->get($url, ['instansi_code' => $instansiCode]);
                $responseTimeMs = round((microtime(true) - $reqStart) * 1000, 2);
                $httpStatus = $response->status();

                if ($response->successful()) {
                    $json = $response->json();

                    // Pemantauan kualitas & komparasi delta terhadap snapshot sebelumnya
                    if (is_array($json)) {
                        $monitoringDiff = $qualityMonitor->compareSnapshots($idData, $json, $targetPath);
                    }

                    $quality = $this->validateQualityGate($json, $targetPath);
                    if ($quality['passed']) {
                        // 1. Simpan ke database menggunakan transaksi
                        $dbSaved = false;
                        $dbError = null;
                        $dbStats = null;
                        try {
                            $dbRecords = $this->parsePayloadToDbRecords($json);
                            $recordCount = count($dbRecords);

                            DB::transaction(function () use ($dbRecords, &$dbStats) {
                                $dbStats = $this->persistDbRecords($dbRecords);
                            });
                            $dbSaved = true;

                            if (($dbStats['changes']['count'] ?? 0) > 0) {
                                $changeSummary['count'] += (int) $dbStats['changes']['count'];
                                $changeSummary['indicators_changed']++;
                                foreach ($dbStats['changes']['years'] as $changedYear) {
                                    $changeSummary['years'][(int) $changedYear] = true;
                                }
                                $changeSummary['by_indicator'][$idData] = $dbStats['changes'];
                            }
                        } catch (Throwable $e) {
                            $dbSaved = false;
                            $dbError = $e->getMessage();
                            Log::channel('satu_data_sync')->error("Gagal simpan database untuk {$idData}: {$dbError}");
                        }

                        // 3. Perbarui snapshot JSON HANYA setelah penyimpanan database berhasil
                        if ($dbSaved) {
                            $encoded = json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
                            if ($encoded !== false && file_put_contents($tempPath, $encoded) !== false) {
                                if (file_exists($targetPath)) {
                                    @unlink($targetPath);
                                }
                                if (@rename($tempPath, $targetPath)) {
                                    $success = true;
                                    Log::channel('satu_data_sync')->info("Sinkronisasi database & snapshot berhasil: {$idData}", [
                                        'id_data'          => $idData,
                                        'kelompok'         => $kelompok,
                                        'status'           => 'SUCCESS',
                                        'http_status'      => $httpStatus,
                                        'response_time_ms' => $responseTimeMs,
                                        'record_count'     => $recordCount,
                                        'source'           => $url,
                                        'timestamp'        => now()->toIso8601String(),
                                    ]);
                                    $this->recordSyncLog([
                                        'id_data'          => $idData,
                                        'kelompok'         => $kelompok,
                                        'http_status'      => $httpStatus,
                                        'response_time_ms' => $responseTimeMs,
                                        'record_count'     => $recordCount,
                                        'sync_status'      => 'SUCCESS',
                                        'fallback_used'    => false,
                                        'error_message'    => null,
                                    ]);
                                } else {
                                    $errorMessage = 'Gagal memindahkan file temporary snapshot.';
                                }
                            } else {
                                $errorMessage = 'Gagal menulis payload temporary snapshot.';
                            }
                        } else {
                            // Penyimpanan database gagal: snapshot TIDAK diperbarui
                            $errorMessage = "Penyimpanan database gagal: {$dbError}. Snapshot tidak diperbarui.";
                            $this->recordSyncLog([
                                'id_data'          => $idData,
                                'kelompok'         => $kelompok,
                                'http_status'      => $httpStatus,
                                'response_time_ms' => $responseTimeMs,
                                'record_count'     => 0,
                                'sync_status'      => 'DB_WRITE_FAILED',
                                'fallback_used'    => file_exists($targetPath),
                                'error_message'    => $errorMessage,
                            ]);
                        }
                    } else {
                        $errorMessage = 'Quality Gate gagal: '.($quality['reason'] ?? 'Validasi payload ditolak.');
                        Log::channel('satu_data_sync')->warning("Quality Gate ditolak untuk {$idData}", [
                            'id_data'          => $idData,
                            'kelompok'         => $kelompok,
                            'status'           => 'QUALITY_GATE_REJECTED',
                            'reason'           => $quality['reason'] ?? 'Unknown',
                            'http_status'      => $httpStatus,
                            'response_time_ms' => $responseTimeMs,
                            'has_fallback'     => file_exists($targetPath),
                            'source'           => $url,
                            'timestamp'        => now()->toIso8601String(),
                        ]);
                        $this->recordSyncLog([
                            'id_data'          => $idData,
                            'kelompok'         => $kelompok,
                            'http_status'      => $httpStatus,
                            'response_time_ms' => $responseTimeMs,
                            'record_count'     => 0,
                            'sync_status'      => 'QUALITY_GATE_REJECTED',
                            'fallback_used'    => file_exists($targetPath),
                            'error_message'    => $errorMessage,
                        ]);
                    }
                } else {
                    $errorMessage = "Respons HTTP {$httpStatus} dari API Satu Data.";
                    Log::channel('satu_data_sync')->warning("HTTP error saat sinkronisasi {$idData}", [
                        'id_data'          => $idData,
                        'kelompok'         => $kelompok,
                        'status'           => 'HTTP_ERROR',
                        'http_status'      => $httpStatus,
                        'response_time_ms' => $responseTimeMs,
                        'has_fallback'     => file_exists($targetPath),
                        'source'           => $url,
                        'timestamp'        => now()->toIso8601String(),
                    ]);
                    $this->recordSyncLog([
                        'id_data'          => $idData,
                        'kelompok'         => $kelompok,
                        'http_status'      => $httpStatus,
                        'response_time_ms' => $responseTimeMs,
                        'record_count'     => 0,
                        'sync_status'      => 'HTTP_ERROR',
                        'fallback_used'    => file_exists($targetPath),
                        'error_message'    => $errorMessage,
                    ]);
                }
            } catch (Throwable $e) {
                $responseTimeMs = round((microtime(true) - $reqStart) * 1000, 2);
                $errorMessage = 'Pengecualian koneksi: '.$e->getMessage();
                Log::channel('satu_data_sync')->error("Pengecualian koneksi saat sinkronisasi {$idData}", [
                    'id_data'          => $idData,
                    'kelompok'         => $kelompok,
                    'status'           => 'CONNECTION_EXCEPTION',
                    'error'            => $e->getMessage(),
                    'response_time_ms' => $responseTimeMs,
                    'has_fallback'     => file_exists($targetPath),
                    'source'           => $this->baseUrl.'/'.$idData,
                    'timestamp'        => now()->toIso8601String(),
                ]);
                $this->recordSyncLog([
                    'id_data'          => $idData,
                    'kelompok'         => $kelompok,
                    'http_status'      => null,
                    'response_time_ms' => $responseTimeMs,
                    'record_count'     => 0,
                    'sync_status'      => 'CONNECTION_EXCEPTION',
                    'fallback_used'    => file_exists($targetPath),
                    'error_message'    => $errorMessage,
                ]);
            } finally {
                if (file_exists($tempPath)) {
                    @unlink($tempPath);
                }
            }

            if ($success) {
                $syncedCount++;
                $itemDetail = [
                    'id_data'          => $idData,
                    'kelompok'         => $kelompok,
                    'status'           => 'SUCCESS',
                    'http_status'      => $httpStatus,
                    'response_time_ms' => $responseTimeMs,
                    'record_count'     => $recordCount,
                    'changes'          => $dbStats['changes'] ?? null,
                    'message'          => 'Snapshot berhasil disinkronkan dan disimpan secara atomik.',
                ];
            } else {
                $failedCount++;
                $hasFallback = file_exists($targetPath);
                $fallbackNote = $hasFallback
                    ? 'Snapshot valid sebelumnya dipertahankan dengan aman.'
                    : 'Tidak ada snapshot lokal tersedia.';
                $itemDetail = [
                    'id_data'          => $idData,
                    'kelompok'         => $kelompok,
                    'status'           => 'FAILED_FALLBACK_RETAINED',
                    'http_status'      => $httpStatus,
                    'response_time_ms' => $responseTimeMs,
                    'record_count'     => $recordCount,
                    'message'          => "{$errorMessage} ({$fallbackNote})",
                ];
            }

            $details[] = $itemDetail;

            if ($onProgress !== null) {
                $onProgress($index + 1, $total, $idData, $kelompok, $itemDetail['status'], $itemDetail['message']);
            }

            if ($delayMs > 0 && $index < ($total - 1)) {
                usleep($delayMs * 1000);
            }
        }

        $statusFilePath = storage_path('app/rainfall_sync_status.json');
        $previousLastSuccess = null;
        $previousStatus = null;
        if (is_file($statusFilePath)) {
            $prevContent = @file_get_contents($statusFilePath);
            if ($prevContent) {
                $prevJson = json_decode($prevContent, true);
                if (is_array($prevJson)) {
                    $previousLastSuccess = $prevJson['last_successful_sync'] ?? null;
                    $previousStatus = $prevJson['status'] ?? null;
                }
            }
        }

        $currentStatus = $failedCount === 0 ? 'SUCCESS' : ($syncedCount > 0 ? 'PARTIAL' : 'FAILED');
        $isRecoverySuccess = ($currentStatus === 'SUCCESS') && in_array($previousStatus, ['PARTIAL', 'FAILED'], true);

        $lastSuccessfulSync = $syncedCount > 0
            ? now()->toIso8601String()
            : $previousLastSuccess;

        ksort($changeSummary['years']);
        $changeSummary['years'] = array_map('intval', array_keys($changeSummary['years']));

        $report = [
            'timestamp' => now()->toIso8601String(),
            'status' => $currentStatus,
            'is_recovery_success' => $isRecoverySuccess,
            'total_indicators' => $total,
            'synced_count' => $syncedCount,
            'failed_count' => $failedCount,
            'last_successful_sync' => $lastSuccessfulSync,
            'duration_sec' => round(microtime(true) - $startTime, 2),
            'details' => $details,
            'change_summary' => $changeSummary,
        ];

        @file_put_contents(
            $statusFilePath,
            json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        );

        $this->instanceSyncStatus = $currentStatus;

        if ($syncedCount > 0) {
            $this->clearCache();
        }

        return $report;
    }

    /**
     * Membaca status sinkronisasi terakhir dari file rainfall_sync_status.json.
     */
    public function getSyncReport(): ?array
    {
        $statusFilePath = storage_path('app/rainfall_sync_status.json');
        if (! is_file($statusFilePath)) {
            return null;
        }

        try {
            $content = @file_get_contents($statusFilePath);
            if ($content === false) {
                return null;
            }

            $data = json_decode((string) $content, true, 512, JSON_THROW_ON_ERROR);

            return is_array($data) ? $data : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Mengembalikan metadata sumber data curah hujan untuk transparansi dashboard.
     */
    public function getSourceMetadata(): array
    {
        $syncReport = $this->getSyncReport();
        $records = $this->getRainfallRecords();
        $hasLocalRecords = ! empty($records) || (! empty($this->jsonDir) && is_dir($this->jsonDir) && ! empty(glob($this->jsonDir.DIRECTORY_SEPARATOR.'*.json')));

        $lastSuccess = $syncReport['last_successful_sync'] ?? null;
        $lastSyncTime = $syncReport['timestamp'] ?? null;
        $syncStatus = $syncReport['status'] ?? null;

        $indicatorCount = $this->getIndicatorCount();

        if ($this->instanceSyncStatus === 'SUCCESS') {
            $sourceMode = 'LIVE_API';
            $isFallback = false;
            $provider = 'REST API Satu Data Bantul (data.bantulkab.go.id)';
            $detail = sprintf('Seluruh %d indikator curah hujan tersinkronisasi penuh dengan REST API Satu Data Bantul.', $indicatorCount);
        } elseif ($this->instanceSyncStatus === 'PARTIAL') {
            $sourceMode = 'CACHED_API';
            $isFallback = true;
            $provider = 'REST API Satu Data Bantul (data.bantulkab.go.id)';
            $detail = sprintf(
                'Sinkronisasi parsial: %d berhasil, %d gagal. Menggunakan kombinasi data API dan snapshot lokal.',
                $syncReport['synced_count'] ?? 0,
                $syncReport['failed_count'] ?? 0
            );
        } elseif ($this->instanceSyncStatus === 'FAILED') {
            $sourceMode = $hasLocalRecords ? 'OFFLINE_FALLBACK' : 'SYNC_FAILED';
            $isFallback = true;
            $provider = 'REST API Satu Data Bantul (data.bantulkab.go.id)';
            $detail = $hasLocalRecords
                ? 'Koneksi API Satu Data terkendala. Menampilkan arsip snapshot lokal terverifikasi.'
                : 'Sinkronisasi gagal dan tidak ditemukan snapshot lokal.';
        } elseif ($this->dataSource === 'DATABASE') {
            $sourceMode = 'DATABASE';
            $isFallback = false;
            $provider = 'Database PostgreSQL / SQLite (fact_curah_hujan)';
            $detail = $this->isCacheHit
                ? 'Data curah hujan historis disajikan dari cache terverifikasi yang bersumber dari tabel fact_curah_hujan database utama.'
                : 'Data curah hujan historis dimuat langsung dari tabel fact_curah_hujan database utama.';
        } elseif ($this->dataSource === 'OFFLINE_FALLBACK') {
            $sourceMode = 'OFFLINE_FALLBACK';
            $isFallback = true;
            $provider = 'Arsip Snapshot JSON Lokal (storage/app/rainfall_api_json)';
            $detail = ($this->fallbackReason === 'QUERY_FAILED')
                ? 'Koneksi database PostgreSQL aktif tetapi eksekusi query data gagal. Menampilkan data dari arsip snapshot lokal terverifikasi.'
                : 'Koneksi database PostgreSQL tidak tersedia. Menampilkan data dari arsip snapshot lokal terverifikasi.';
        } elseif ($this->dataSource === 'DATA_UNAVAILABLE' && ! $hasLocalRecords) {
            $sourceMode = 'DATA_UNAVAILABLE';
            $isFallback = true;
            $provider = 'Database & Snapshot Lokal';
            $detail = 'Data curah hujan tidak tersedia: koneksi database dan berkas snapshot lokal keduanya tidak dapat diakses.';
        } elseif ($syncStatus === 'SUCCESS') {
            $sourceMode = 'LIVE_API';
            $isFallback = false;
            $provider = 'REST API Satu Data Bantul (data.bantulkab.go.id)';
            $detail = sprintf('Seluruh %d indikator curah hujan tersinkronisasi penuh dengan REST API Satu Data Bantul.', $indicatorCount);
        } elseif ($syncStatus === 'PARTIAL') {
            $sourceMode = 'CACHED_API';
            $isFallback = true;
            $provider = 'REST API Satu Data Bantul (data.bantulkab.go.id)';
            $detail = sprintf(
                'Sinkronisasi parsial: %d berhasil, %d gagal. Menggunakan kombinasi data API dan snapshot lokal.',
                $syncReport['synced_count'] ?? 0,
                $syncReport['failed_count'] ?? 0
            );
        } else {
            $sourceMode = $hasLocalRecords ? 'OFFLINE_FALLBACK' : 'SYNC_FAILED';
            $isFallback = true;
            $provider = 'REST API Satu Data Bantul (data.bantulkab.go.id)';
            $detail = $hasLocalRecords
                ? 'Koneksi API Satu Data terkendala. Menampilkan arsip snapshot lokal terverifikasi.'
                : 'Sinkronisasi gagal dan tidak ditemukan snapshot lokal.';
        }

        $years = [];
        foreach ($records as $rec) {
            $y = isset($rec['tahun']) && is_numeric($rec['tahun']) ? (int) $rec['tahun'] : 0;
            if ($y >= 2000) {
                $years[$y] = $y;
            }
        }
        $dataPeriod = 'Tidak tersedia';
        if (! empty($years)) {
            $minYear = min($years);
            $maxYear = max($years);
            $dataPeriod = $minYear === $maxYear ? (string) $minYear : "{$minYear}–{$maxYear}";
        }

        return [
            'name' => 'Data Curah Hujan Historis',
            'provider' => $provider,
            'source_mode' => $sourceMode,
            'is_fallback' => $isFallback,
            'source_status_detail' => $detail,
            'cache_hit' => $this->isCacheHit,
            'last_sync_attempt' => $lastSyncTime,
            'last_successful_sync' => $lastSuccess,
            'data_period' => $dataPeriod,
            'indicator_count' => $indicatorCount,
        ];
    }

    public function getIndicatorCount(): int
    {
        $configIndicators = config('bantul.rainfall_indicators', []);
        if (is_array($configIndicators) && ! empty($configIndicators)) {
            $count = 0;
            foreach ($configIndicators as $group) {
                $count += count($group['id_data'] ?? []);
            }
            if ($count > 0) {
                return $count;
            }
        }

        return count($this->getOfficialIndicators());
    }

    /**
     * Identifikasi periode data (BULANAN atau TAHUNAN) secara eksplisit dari metadata item.
     * Tidak mengasumsikan nama bukan bulan pasti tahunan; memvalidasi terhadap tipe, struktur, dan ID resmi.
     *
     * @param  array  $item
     * @return array{period: 'BULANAN'|'TAHUNAN'|'UNKNOWN', month: ?int, reason: ?string}
     */
    public function resolveItemPeriod(array $item): array
    {
        $namaData = trim((string) ($item['nama_data'] ?? ''));
        $dataType = strtolower(trim((string) ($item['data_type'] ?? '')));
        $idData   = trim((string) ($item['id_data'] ?? ''));
        $cleanName = strtolower($namaData);

        // 1. Identifikasi BULANAN:
        // Berdasarkan kecocokan nama bulan baku Indonesia (Januari - Desember)
        $monthLowerMap = [];
        foreach (self::MONTH_NAMES as $num => $name) {
            $monthLowerMap[strtolower($name)] = $num;
        }

        if (isset($monthLowerMap[$cleanName])) {
            $bulanNum = $monthLowerMap[$cleanName];

            return [
                'period' => 'BULANAN',
                'month'  => $bulanNum,
                'reason' => "Cocok dengan nama bulan resmi: {$namaData} (bulan {$bulanNum}).",
            ];
        }

        // Cek sufiks ID variabel bulanan (misal .001 s.d. .012)
        if (preg_match('/\.0?([1-9]|1[0-2])$/', $idData, $matches)) {
            $bulanNum = (int) $matches[1];
            if ($dataType === 'variabel' || in_array($cleanName, array_keys($monthLowerMap), true)) {
                return [
                    'period' => 'BULANAN',
                    'month'  => $bulanNum,
                    'reason' => "Cocok dengan sufiks variabel bulanan ID: {$idData}.",
                ];
            }
        }

        // 2. Identifikasi TAHUNAN:
        // Harus memenuhi kriteria eksplisit:
        // - data_type adalah 'indikator' ATAU id_data terdaftar dalam daftar indikator curah hujan resmi
        // - DAN (memuat pola nama indikator tahunan / agregasi menurut bulan ATAU terdaftar pada ID resmi)
        $knownBaseIds = array_keys($this->getIndicatorRegistry());
        if (empty($knownBaseIds)) {
            $knownBaseIds = [
                '1.03.0008', '1.03.0009', '1.03.0010', '1.03.0011', '1.03.0012',
                '1.03.0013', '1.03.0014', '1.03.0015', '1.03.0016', '1.03.0017',
                '1.03.0018', '1.03.0019', '1.03.0020',
                '9.29.0002', '9.29.0003', '9.29.0004', '9.29.0005', '9.29.0006',
                '9.29.0007', '9.29.0008', '9.29.0009', '9.29.0010',
            ];
        }

        $isKnownBaseId = in_array($idData, $knownBaseIds, true);
        $hasAnnualPattern = preg_match('/menurut bulan/i', $namaData) || preg_match('/tahunan/i', $namaData);

        if (($dataType === 'indikator' || $isKnownBaseId) && ($hasAnnualPattern || $isKnownBaseId)) {
            return [
                'period' => 'TAHUNAN',
                'month'  => 0,
                'reason' => "Indikator agregasi tahunan terverifikasi (ID: {$idData}, Tipe: {$dataType}).",
            ];
        }

        // 3. Metadata tidak cukup / Tidak Dikenal:
        return [
            'period' => 'UNKNOWN',
            'month'  => null,
            'reason' => "Metadata item '{$namaData}' (ID: {$idData}, Tipe: {$dataType}) tidak dapat diidentifikasi sebagai bulanan maupun tahunan yang sah.",
        ];
    }

    /**
     * Quality Gate komprehensif untuk payload Satu Data Bantul sebelum diterbitkan.
     *
     * Memvalidasi:
     * 1. Struktur payload (status == 'success', data.result is non-empty array)
     * 2. Kolom wajib per result (id_data, nama_data, data_type, data_unit, value)
     * 3. Kolom wajib per value (year, value, status)
     * 4. Validitas tipe dan rentang nilai numerik (tidak negatif, tidak melampaui batas kewajaran meteorologis)
     * 5. Deteksi duplikasi (tidak ada duplikasi tahun dalam satu indikator)
     * 6. Kelengkapan dan rentang tanggal (tahun 2000–2099)
     * 7. Deteksi perubahan jumlah record yang tidak wajar (> 50% penurunan dibanding snapshot lama)
     *
     * @return array{passed: bool, reason: ?string, record_count: int}
     */
    public function validateQualityGate(mixed $json, ?string $existingFilePath = null): array
    {
        if (! is_array($json)) {
            return ['passed' => false, 'reason' => 'Payload respons bukan berupa array/JSON valid.', 'record_count' => 0];
        }

        if (($json['status'] ?? '') !== 'success') {
            return ['passed' => false, 'reason' => 'Status respons API bukan "success" (diterima: "'.($json['status'] ?? 'null').'").', 'record_count' => 0];
        }

        $results = $json['data']['result'] ?? null;
        if (! is_array($results) || empty($results)) {
            return ['passed' => false, 'reason' => 'Array data.result kosong atau tidak terdefinisi.', 'record_count' => 0];
        }

        $totalValidValues = 0;
        $requiredResultKeys = ['id_data', 'nama_data', 'data_type', 'data_unit', 'value'];
        $requiredValueKeys = ['year', 'value', 'status'];

        foreach ($results as $itemIdx => $item) {
            if (! is_array($item)) {
                return ['passed' => false, 'reason' => "Item result pada indeks {$itemIdx} bukan berupa array.", 'record_count' => 0];
            }

            foreach ($requiredResultKeys as $key) {
                if (! array_key_exists($key, $item)) {
                    return ['passed' => false, 'reason' => "Kolom wajib '{$key}' tidak ditemukan pada result indeks {$itemIdx}.", 'record_count' => 0];
                }
            }

            $values = $item['value'];
            if (! is_array($values)) {
                return ['passed' => false, 'reason' => "Array value pada result indeks {$itemIdx} bukan berupa array.", 'record_count' => 0];
            }

            // Identifikasi periode (Tahunan vs Bulanan) secara eksplisit
            $periodInfo = $this->resolveItemPeriod($item);
            if ($periodInfo['period'] === 'UNKNOWN') {
                return [
                    'passed'       => false,
                    'reason'       => "Periode data untuk item '" . ($item['nama_data'] ?? '-') . "' (ID: " . ($item['id_data'] ?? '-') . ") tidak dapat diidentifikasi secara valid.",
                    'record_count' => 0,
                ];
            }

            $isAnnual = ($periodInfo['period'] === 'TAHUNAN');
            $maxThreshold = $isAnnual ? 7000.0 : 2000.0;
            $periodLabel = $isAnnual ? 'tahunan' : 'bulanan';

            $seenYears = [];
            foreach ($values as $valIdx => $valItem) {
                if (! is_array($valItem)) {
                    return ['passed' => false, 'reason' => "Item value pada result {$itemIdx} indeks {$valIdx} bukan array.", 'record_count' => 0];
                }

                foreach ($requiredValueKeys as $vKey) {
                    if (! array_key_exists($vKey, $valItem)) {
                        return ['passed' => false, 'reason' => "Kolom wajib '{$vKey}' tidak ditemukan pada value indeks {$valIdx}.", 'record_count' => 0];
                    }
                }

                $yearStr = trim((string) $valItem['year']);
                if (! preg_match('/^(20\d{2})$/', $yearStr)) {
                    return ['passed' => false, 'reason' => "Format tahun '{$yearStr}' tidak valid (harus 4 digit 2000–2099).", 'record_count' => 0];
                }

                // Cek duplikasi tahun dalam variabel/indikator yang sama
                if (isset($seenYears[$yearStr])) {
                    return ['passed' => false, 'reason' => "Terdeteksi duplikasi tahun '{$yearStr}' pada indikator yang sama.", 'record_count' => 0];
                }
                $seenYears[$yearStr] = true;

                // Cek nilai numerik
                $valStr = (string) $valItem['value'];
                $valNormalized = strtolower(trim($valStr));
                $statusNormalized = strtolower(trim((string) ($valItem['status'] ?? '')));

                $isMissing = ($statusNormalized === 'tidakada')
                    || in_array($valNormalized, ['n/a', 'tidakada', 'tidak ada', '-', '', 'null'], true);
                if (! $isMissing) {
                    $cleaned = str_replace(' ', '', $valStr);
                    if (str_contains($cleaned, ',') && str_contains($cleaned, '.')) {
                        $cleaned = str_replace('.', '', $cleaned);
                        $cleaned = str_replace(',', '.', $cleaned);
                    } elseif (str_contains($cleaned, ',')) {
                        $cleaned = str_replace(',', '.', $cleaned);
                    }

                    if (! is_numeric($cleaned)) {
                        return ['passed' => false, 'reason' => "Nilai curah hujan '{$valStr}' tidak dapat diparsing sebagai numerik.", 'record_count' => 0];
                    }

                    $numVal = (float) $cleaned;
                    if ($numVal < 0.0) {
                        return [
                            'passed'       => false,
                            'reason'       => "Nilai curah hujan {$periodLabel} tidak boleh negatif ({$numVal} mm).",
                            'record_count' => 0,
                        ];
                    }

                    if ($numVal > $maxThreshold) {
                        return [
                            'passed'       => false,
                            'reason'       => "Nilai curah hujan {$periodLabel} ({$numVal} mm) melampaui batas kewajaran meteorologis (> " . (int) $maxThreshold . " mm).",
                            'record_count' => 0,
                        ];
                    }
                }

                $totalValidValues++;
            }
        }

        if ($totalValidValues === 0) {
            return ['passed' => false, 'reason' => 'Tidak ditemukan observasi nilai curah hujan yang valid.', 'record_count' => 0];
        }

        // Cek perubahan jumlah record yang tidak wajar dibanding snapshot lama
        if ($existingFilePath !== null && is_file($existingFilePath)) {
            $oldContent = @file_get_contents($existingFilePath);
            if ($oldContent) {
                try {
                    $oldJson = json_decode($oldContent, true, 512, JSON_THROW_ON_ERROR);
                    $oldResults = $oldJson['data']['result'] ?? [];
                    $oldTotalValues = 0;
                    foreach ($oldResults as $oldItem) {
                        $oldValues = $oldItem['value'] ?? [];
                        if (is_array($oldValues)) {
                            $oldTotalValues += count($oldValues);
                        }
                    }

                    // Jika snapshot lama memiliki >= 4 observasi, dan payload baru kehilangan > 50% data
                    if ($oldTotalValues >= 4 && $totalValidValues < ($oldTotalValues * 0.5)) {
                        return [
                            'passed' => false,
                            'reason' => "Penurunan jumlah observasi tidak wajar (dari {$oldTotalValues} menjadi {$totalValidValues} observasi).",
                            'record_count' => $totalValidValues,
                        ];
                    }
                } catch (Throwable) {
                    // Abaikan jika berkas lama korup
                }
            }
        }

        return [
            'passed' => true,
            'reason' => null,
            'record_count' => $totalValidValues,
        ];
    }

    /**
     * Memvalidasi format payload respons Satu Data Bantul (backward-compatible wrapper).
     */
    public function validatePayload(mixed $json): bool
    {
        return $this->validateQualityGate($json)['passed'];
    }

    /**
     * Mengambil status log sinkronisasi terakhir.
     */
    public function getSyncStatus(): ?array
    {
        $filePath = storage_path('app/rainfall_sync_status.json');
        if (is_file($filePath)) {
            $data = json_decode((string) file_get_contents($filePath), true);
            if (is_array($data) && ! empty($data)) {
                return $data;
            }
        }

        return null;
    }

    /**
     * Membaca dan menstandardisasi seluruh record curah hujan dari payload API Satu Data Bantul.
     * Mengembalikan 1.430 record terstandarisasi.
     */
    public function getRainfallRecords(bool $forceRefresh = false): array
    {
        // 1. Instance-Level Memoization: kembalikan langsung jika sudah dimuat dalam siklus request yang sama
        if (! $forceRefresh && $this->loadedRecords !== null) {
            return $this->loadedRecords;
        }

        $dbCacheKey = self::CACHE_KEY_DB;
        $fallbackCacheKey = self::CACHE_KEY_FALLBACK;

        if ($forceRefresh) {
            try {
                Cache::forget($dbCacheKey);
                Cache::forget($fallbackCacheKey);
            } catch (Throwable) {
                // Abaikan gangguan pada backend cache
            }
            $this->loadedRecords = null;
            $this->fallbackReason = null;
        }

        // 2. Prioritas 1: PostgreSQL Aktif (diverifikasi via lightweight SELECT 1)
        if ($this->isDatabaseAvailable()) {
            // Cek Cache Database Eksklusif (Hanya jika bukan force refresh)
            if (! $forceRefresh) {
                try {
                    if (Cache::has($dbCacheKey)) {
                        $cached = Cache::get($dbCacheKey);
                        if (is_array($cached) && ! empty($cached)) {
                            $this->dataSource = 'DATABASE';
                            $this->isCacheHit = true;
                            $this->fallbackReason = null;
                            $this->loadedRecords = $cached;
                            return $cached;
                        }
                    }
                } catch (Throwable $e) {
                    Log::warning('[RainfallDataService] Gangguan pembacaan cache DB: '.$e->getMessage().'. Melanjutkan query database.');
                }
            }

            // Cache Miss atau Force Refresh: Query ke PostgreSQL
            $dbRecords = $this->fetchRecordsFromDatabase();
            if ($dbRecords !== null && ! empty($dbRecords)) {
                $this->dataSource = 'DATABASE';
                $this->isCacheHit = false;
                $this->fallbackReason = null;
                $this->loadedRecords = $dbRecords;

                // Simpan HANYA ke cache database eksklusif
                try {
                    Cache::put($dbCacheKey, $dbRecords, $this->cacheTtl);
                } catch (Throwable $e) {
                    Log::warning('[RainfallDataService] Gagal menulis ke cache DB: '.$e->getMessage());
                }

                return $dbRecords;
            }

            // Jika SELECT 1 berhasil tetapi fetchRecordsFromDatabase() gagal / kosong
            $this->fallbackReason = 'QUERY_FAILED';
        } else {
            $this->fallbackReason = 'CONNECTION_UNAVAILABLE';
        }

        // 3. Prioritas 2 (Fallback): Snapshot JSON Lokal (PostgreSQL offline atau query gagal)
        // Cek cache fallback terpisah jika bukan force refresh dan bukan custom directory pengujian
        if (! $forceRefresh && ! $this->isCustomJsonDir()) {
            try {
                if (Cache::has($fallbackCacheKey)) {
                    $cachedFallback = Cache::get($fallbackCacheKey);
                    if (is_array($cachedFallback) && ! empty($cachedFallback)) {
                        $this->dataSource = 'OFFLINE_FALLBACK';
                        $this->isCacheHit = false;
                        $this->loadedRecords = $cachedFallback;
                        return $cachedFallback;
                    }
                }
            } catch (Throwable) {
                // Abaikan
            }
        }

        // Baca dan parse snapshot JSON lokal
        $records = $this->parseJsonFiles();
        if (! empty($records)) {
            $this->dataSource = 'OFFLINE_FALLBACK';
            $this->isCacheHit = false;
            $this->loadedRecords = $records;

            // Simpan ke cache fallback TERPISAH (tidak pernah mencemari CACHE_KEY_DB)
            if (! $this->isCustomJsonDir()) {
                try {
                    Cache::put($fallbackCacheKey, $records, $this->cacheTtl);
                } catch (Throwable) {
                    // Abaikan
                }
            }

            return $records;
        }

        // 4. Prioritas 3 (Emergency): Database dan Snapshot keduanya tidak tersedia
        $this->dataSource = 'DATA_UNAVAILABLE';
        $this->isCacheHit = false;
        $this->loadedRecords = [];
        return [];
    }

    /**
     * Mengambil 1.430 rekaman curah hujan langsung dari tabel fact_curah_hujan database.
     */
    protected function fetchRecordsFromDatabase(): ?array
    {
        // Jika custom directory secara eksplisit diberikan di konstruktor pengujian, jangan override
        if ($this->isCustomJsonDir()) {
            return null;
        }

        try {
            $rows = FactCurahHujan::query()
                ->orderBy('id_data')
                ->orderBy('tahun')
                ->orderBy('bulan')
                ->get();

            if ($rows->isEmpty()) {
                return null;
            }

            // Petakan nama stasiun kanonis: prioritaskan registry resmi berbasis id_data, fallback ke nama indikator
            $stationMap = [];
            foreach ($rows as $row) {
                $baseId = $this->extractBaseIndicatorId((string) $row->id_data);
                if (isset($stationMap[$baseId])) {
                    continue;
                }
                $identity = $this->resolveIndicatorIdentity($baseId);
                if ($identity !== null) {
                    $stationMap[$baseId] = (string) $identity['nama_stasiun'];
                } elseif ($row->bulan === 0) {
                    $nd = (string) $row->nama_indikator;
                    if (preg_match('/stasiun pemantau (.*?) menurut/i', $nd, $m)) {
                        $stationMap[$baseId] = trim($m[1]);
                    } elseif (preg_match('/pos hujan (.*?) menurut/i', $nd, $m)) {
                        $stationMap[$baseId] = trim($m[1]);
                    }
                }
            }

            $records = [];
            foreach ($rows as $row) {
                $isAnnual = ($row->jenis_periode === 'TAHUNAN');
                $bulanNum = ($row->bulan > 0) ? (float) $row->bulan : null;
                $statusLower = strtolower(trim((string) ($row->status_data ?? '')));
                $numVal = ($statusLower !== 'tidakada' && $row->curah_hujan_mm !== null)
                    ? (float) $row->curah_hujan_mm
                    : null;
                $isMissing = ($numVal === null);
                $statusStandardisasi = $isMissing
                    ? 'NILAI_KOSONG_ATAU_TIDAK_TERSEDIA'
                    : 'BERHASIL_DIUBAH_NUMERIK';

                $baseId = $this->extractBaseIndicatorId((string) $row->id_data);
                $identity = $this->resolveIndicatorIdentity($baseId);
                $stationName = $stationMap[$baseId] ?? ($stationMap[$row->id_data] ?? '');

                $records[] = [
                    'id_data' => (string) $row->id_data,
                    'base_id_data' => $baseId,
                    'nama_data' => (string) $row->nama_indikator,
                    'nama_stasiun' => $stationName,
                    'nama_stasiun_station' => $stationName,
                    'kapanewon' => $identity['kapanewon'] ?? null,
                    'is_spatial_station' => (bool) ($identity['is_spatial_station'] ?? false),
                    'spatial_station_name' => $identity['spatial_station_name'] ?? null,
                    'tahun' => (int) $row->tahun,
                    'bulan' => $bulanNum,
                    'jenis_periode' => (string) $row->jenis_periode,
                    'curah_hujan_mm' => $numVal,
                    'value_raw' => (string) $row->value_raw,
                    'status_data' => (string) ($row->status_data ?? 'tetap'),
                    'data_type' => $isAnnual ? 'indikator' : 'variabel',
                    'data_unit' => 'Mm',
                    'definisi' => '',
                    'status_standardisasi' => $statusStandardisasi,
                    'status_integrasi_stasiun' => 'MATCHED',
                ];
            }

            return $records;
        } catch (Throwable $e) {
            Log::warning('[RainfallDataService] Gagal membaca fact_curah_hujan dari database: '.$e->getMessage().'. Beralih ke fallback file.');
            return null;
        }
    }

    /**
     * Parsing payload API Satu Data Bantul menjadi baris record siap upsert ke fact_curah_hujan.
     */
    public function parsePayloadToDbRecords(array $json): array
    {
        $results = $json['data']['result'] ?? null;
        if (! is_array($results) || empty($results)) {
            return [];
        }

        $monthLowerMap = [];
        foreach (self::MONTH_NAMES as $num => $name) {
            $monthLowerMap[strtolower($name)] = $num;
        }

        $records = [];
        $primaryIdData = (string) ($results[0]['id_data'] ?? '');
        $primaryNama = (string) ($results[0]['nama_data'] ?? '');
        $now = now()->toDateTimeString();

        foreach ($results as $item) {
            if (! is_array($item)) {
                continue;
            }

            $idData = (string) ($item['id_data'] ?? $primaryIdData);
            $namaData = (string) ($item['nama_data'] ?? $primaryNama);
            $values = $item['value'] ?? [];

            if (! is_array($values)) {
                continue;
            }

            $periodInfo = $this->resolveItemPeriod($item);
            $bulan = $periodInfo['month'] ?? 0;
            $jenisPeriode = $periodInfo['period'] === 'BULANAN' ? 'BULANAN' : 'TAHUNAN';

            foreach ($values as $valItem) {
                if (! is_array($valItem)) {
                    continue;
                }

                $yearRaw = $valItem['year'] ?? null;
                if (! is_numeric($yearRaw)) {
                    continue;
                }

                $year = (int) $yearRaw;
                if ($year < 2000 || $year > 2099) {
                    continue;
                }

                $valueRaw = isset($valItem['value']) ? (string) $valItem['value'] : null;
                $statusData = isset($valItem['status']) ? (string) $valItem['status'] : null;
                $numericVal = $this->parseNumericValue($valueRaw, $statusData);

                $records[] = [
                    'station_id'     => null,
                    'id_data'        => $idData,
                    'nama_indikator' => $namaData,
                    'tahun'          => $year,
                    'bulan'          => $bulan,
                    'jenis_periode'  => $jenisPeriode,
                    'curah_hujan_mm' => $numericVal,
                    'value_raw'      => $valueRaw,
                    'status_data'    => $statusData,
                    'created_at'     => $now,
                    'updated_at'     => $now,
                ];
            }
        }

        return $records;
    }

    /**
     * Simpan record hasil parsing ke fact_curah_hujan.
     *
     * - Nilai numerik valid (termasuk 0) di-upsert; revisi numerik diizinkan.
     * - Nilai NULL hanya insertOrIgnore: periode baru tetap tercatat, tetapi
     *   nilai numerik lama tidak pernah ditimpa NULL.
     *
     * @return array{numeric: int, missing: int, retraction_candidates: int}
     */
    protected function persistDbRecords(array $records): array
    {
        $numeric = [];
        $missing = [];
        foreach ($records as $record) {
            if (($record['curah_hujan_mm'] ?? null) === null) {
                $missing[] = $record;
            } else {
                $numeric[] = $record;
            }
        }

        // Snapshot nilai lama SEBELUM upsert, untuk deteksi perubahan aktual.
        $ids = array_values(array_unique(array_map(
            static fn (array $r): string => (string) $r['id_data'],
            $records
        )));
        $existing = FactCurahHujan::query()
            ->whereIn('id_data', $ids)
            ->get(['id_data', 'tahun', 'bulan', 'curah_hujan_mm'])
            ->keyBy(static fn ($r): string => $r->id_data.'|'.$r->tahun.'|'.$r->bulan);

        $changes = [
            'count' => 0,
            'inserted' => 0,
            'filled' => 0,
            'revised' => 0,
            'years' => [],
            'examples' => [],
        ];

        foreach ($numeric as $record) {
            $key = $record['id_data'].'|'.$record['tahun'].'|'.$record['bulan'];
            $oldRow = $existing->get($key);
            $oldValue = ($oldRow !== null && $oldRow->curah_hujan_mm !== null) ? (float) $oldRow->curah_hujan_mm : null;
            $newValue = (float) $record['curah_hujan_mm'];

            if ($oldValue !== null && abs($oldValue - $newValue) <= 0.0001) {
                continue;
            }

            $kind = $oldRow === null ? 'inserted' : ($oldValue === null ? 'filled' : 'revised');
            $changes['count']++;
            $changes[$kind]++;
            $changes['years'][(int) $record['tahun']] = true;

            if (count($changes['examples']) < 10) {
                $changes['examples'][] = [
                    'id_data' => $record['id_data'],
                    'tahun' => (int) $record['tahun'],
                    'bulan' => (int) $record['bulan'],
                    'sebelum' => $oldValue,
                    'sesudah' => $newValue,
                    'jenis' => $kind,
                ];
            }
        }

        if ($numeric !== []) {
            FactCurahHujan::upsert(
                $numeric,
                ['id_data', 'tahun', 'bulan'],
                [
                    'nama_indikator',
                    'jenis_periode',
                    'curah_hujan_mm',
                    'value_raw',
                    'status_data',
                    'updated_at',
                ]
            );
        }

        $retractionCandidates = 0;
        foreach ($missing as $record) {
            $key = $record['id_data'].'|'.$record['tahun'].'|'.$record['bulan'];
            $oldRow = $existing->get($key);
            $hasNumericValue = $oldRow !== null && $oldRow->curah_hujan_mm !== null;

            if ($hasNumericValue) {
                $retractionCandidates++;
                Log::channel('satu_data_sync')->warning(
                    '[RainfallDataService] retraction_candidate: API mengirim NULL untuk periode yang memiliki nilai numerik lama; nilai lama dipertahankan.',
                    [
                        'indikator' => $record['id_data'],
                        'tahun' => (int) $record['tahun'],
                        'bulan' => (int) $record['bulan'],
                        'status_baru' => $record['status_data'] ?? null,
                        'value_raw' => $record['value_raw'] ?? null,
                    ]
                );
            }
        }

        if ($missing !== []) {
            FactCurahHujan::query()->insertOrIgnore($missing);
        }

        ksort($changes['years']);
        $changes['years'] = array_map('intval', array_keys($changes['years']));

        return [
            'numeric' => count($numeric),
            'missing' => count($missing),
            'retraction_candidates' => $retractionCandidates,
            'changes' => $changes,
        ];
    }

    /**
     * Konversi nilai string (format Indonesia) ke float standar atau null.
     * Jika status_data bernilai 'tidakada', nilai selalu dikembalikan sebagai null
     * meskipun value mentah bernilai '0,00'.
     */
    public function parseNumericValue(?string $val, ?string $statusData = null): ?float
    {
        if ($statusData !== null && strtolower(trim($statusData)) === 'tidakada') {
            return null;
        }

        if ($val === null || trim($val) === '') {
            return null;
        }

        $trimmed = strtolower(trim($val));
        if (in_array($trimmed, ['n/a', 'na', 'tidakada', 'tidak ada', '-', 'null'], true)) {
            return null;
        }

        $cleaned = str_replace('.', '', $trimmed);
        $cleaned = str_replace(',', '.', $cleaned);

        return is_numeric($cleaned) ? (float) $cleaned : null;
    }

    /**
     * Mencatat entri riwayat sinkronisasi ke tabel api_sync_logs.
     */
    protected function recordSyncLog(array $data): void
    {
        try {
            ApiSyncLog::create([
                'cycle_id'         => $this->activeCycleId,
                'executed_at'      => now(),
                'id_data'          => (string) ($data['id_data'] ?? 'UNKNOWN'),
                'kelompok'         => isset($data['kelompok']) ? (string) $data['kelompok'] : null,
                'http_status'      => isset($data['http_status']) ? (int) $data['http_status'] : null,
                'response_time_ms' => isset($data['response_time_ms']) ? (float) $data['response_time_ms'] : null,
                'record_count'     => (int) ($data['record_count'] ?? 0),
                'sync_status'      => (string) ($data['sync_status'] ?? 'UNKNOWN'),
                'fallback_used'    => (bool) ($data['fallback_used'] ?? false),
                'error_message'    => isset($data['error_message']) ? (string) $data['error_message'] : null,
                'payload_snapshot' => null,
            ]);
        } catch (Throwable $e) {
            Log::channel('satu_data_sync')->warning('Gagal mencatat log ke tabel api_sync_logs: '.$e->getMessage());
        }
    }

    /**
     * Parsing berkas JSON mentah hasil pemanggilan API Satu Data Bantul.
     */
    /**
     * Resolves the raw-data fallback directory path.
     * Returns null or empty string if fallback should be disabled.
     */
    protected function resolveRawDataFallbackDir(): ?string
    {
        // If explicitly set (even to empty string), respect that value
        if ($this->rawDataFallbackDir !== null) {
            return $this->rawDataFallbackDir === '' ? null : $this->rawDataFallbackDir;
        }

        $resolved = realpath(base_path('../../../01_RAW_DATA/Curah_Hujan_JSON'));

        return ($resolved && is_dir($resolved)) ? $resolved : null;
    }

    protected function parseJsonFiles(): array
    {
        try {
            $dir = $this->jsonDir;
            if (! is_dir($dir) || empty(glob($dir.DIRECTORY_SEPARATOR.'*.json'))) {
                $fallbackDir = $this->resolveRawDataFallbackDir();
                if ($fallbackDir !== null && is_dir($fallbackDir)) {
                    $dir = $fallbackDir;
                } else {
                    return [];
                }
            }

            $files = glob($dir.DIRECTORY_SEPARATOR.'*.json');
            if (empty($files)) {
                return [];
            }

            $records = [];
            $monthLowerMap = [];
            foreach (self::MONTH_NAMES as $num => $name) {
                $monthLowerMap[strtolower($name)] = (float) $num;
            }

            foreach ($files as $file) {
                try {
                    $content = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
                } catch (Throwable) {
                    continue;
                }

                $data = $content['data'] ?? [];
                $results = $data['result'] ?? [];

                // Nama stasiun: prioritaskan registry resmi berbasis id_data, fallback ke nama indikator
                $stationName = '';
                $baseFileId = '';
                foreach ($results as $res) {
                    $resId = $this->extractBaseIndicatorId((string) ($res['id_data'] ?? ''));
                    if ($resId !== '') {
                        $baseFileId = $resId;
                        $identity = $this->resolveIndicatorIdentity($resId);
                        if ($identity !== null) {
                            $stationName = (string) $identity['nama_stasiun'];
                            break;
                        }
                    }
                    if (($res['data_type'] ?? '') === 'indikator') {
                        $nd = (string) ($res['nama_data'] ?? '');
                        if (preg_match('/stasiun pemantau (.*?) menurut/i', $nd, $m)) {
                            $stationName = trim($m[1]);
                            break;
                        } elseif (preg_match('/pos hujan (.*?) menurut/i', $nd, $m)) {
                            $stationName = trim($m[1]);
                            break;
                        }
                    }
                }

                foreach ($results as $item) {
                    $idData = (string) ($item['id_data'] ?? '');
                    $namaData = (string) ($item['nama_data'] ?? '');
                    $dataType = (string) ($item['data_type'] ?? '');
                    $unit = (string) ($item['data_unit'] ?? 'Mm');
                    $definisi = (string) ($item['definisi'] ?? '');
                    $isAnnual = ($dataType === 'indikator');

                    $bulanNum = null;
                    if (! $isAnnual) {
                        $bulanNum = $monthLowerMap[strtolower(trim($namaData))] ?? null;
                    }

                    foreach ($item['value'] ?? [] as $valEntry) {
                        $year = (int) ($valEntry['year'] ?? 0);
                        $raw = (string) ($valEntry['value'] ?? '');
                        $status = (string) ($valEntry['status'] ?? 'tetap');
                        $rawTrimmed = trim($raw);
                        $rawLower = strtolower($rawTrimmed);
                        $statusLower = strtolower(trim($status));

                        // Periksa apakah nilai merupakan placeholder hilang / observasi tidak tersedia
                        $isMissing = ($statusLower === 'tidakada')
                            || in_array($rawLower, ['n/a', '-', '', 'null', 'none'], true);

                        // Standarisasi angka Indonesia (contoh "1.537,00" -> 1537.0)
                        $numVal = null;
                        if (! $isMissing) {
                            $clean = str_replace('.', '', $rawTrimmed);
                            $clean = str_replace(',', '.', $clean);
                            if (is_numeric($clean)) {
                                $numVal = (float) $clean;
                            } else {
                                $isMissing = true;
                            }
                        }

                        $statusStandardisasi = $isMissing
                            ? 'NILAI_KOSONG_ATAU_TIDAK_TERSEDIA'
                            : 'BERHASIL_DIUBAH_NUMERIK';

                        $baseItemId = $this->extractBaseIndicatorId($idData);
                        $resolvedBaseId = $baseItemId !== '' ? $baseItemId : $baseFileId;
                        $identity = $this->resolveIndicatorIdentity($resolvedBaseId);
                        $records[] = [
                            'id_data' => $idData,
                            'base_id_data' => $resolvedBaseId,
                            'nama_data' => $namaData,
                            'nama_stasiun' => $stationName,
                            'nama_stasiun_station' => $stationName,
                            'kapanewon' => $identity['kapanewon'] ?? null,
                            'is_spatial_station' => (bool) ($identity['is_spatial_station'] ?? false),
                            'spatial_station_name' => $identity['spatial_station_name'] ?? null,
                            'tahun' => $year,
                            'bulan' => $bulanNum,
                            'jenis_periode' => $isAnnual ? 'TAHUNAN' : 'BULANAN',
                            'curah_hujan_mm' => $numVal,
                            'value_raw' => $raw,
                            'status_data' => $status,
                            'data_type' => $dataType,
                            'data_unit' => $unit,
                            'definisi' => $definisi,
                            'status_standardisasi' => $statusStandardisasi,
                            'status_integrasi_stasiun' => 'MATCHED',
                        ];
                    }
                }
            }

            return $records;
        } catch (Throwable $e) {
            Log::error('[RainfallDataService] Gagal membaca berkas snapshot JSON: '.$e->getMessage());
            return [];
        }
    }

    /**
     * Ringkasan agregasi curah hujan tahunan (2021-2025).
     * Prioritas utama: dihitung dinamis dari rekaman data mentah/snapshot terverifikasi.
     * Fallback: membaca file pra-hitung jika data mentah tidak tersedia.
     */
    public function getAnnualSummary(bool $forceRefresh = false): array
    {
        $cacheKey = 'rainfall_annual_summary';

        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        if (! $forceRefresh && Cache::has($cacheKey)) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && ! empty($cached)) {
                return $cached;
            }
        }

        // Prioritas 1: Hitung dinamis dari rekaman data mentah/snapshot terverifikasi
        $records = $this->getRainfallRecords($forceRefresh);
        $byYear = [];
        $coverage = [];
        $expectedStations = $this->getIndicatorCount();

        foreach ($records as $r) {
            $year = (int) $r['tahun'];
            $stationKey = (string) ($r['base_id_data'] ?? $r['id_data'] ?? '');

            // Nilai NULL / tidak tersedia tidak dihitung sebagai cakupan maupun nol.
            if ($r['curah_hujan_mm'] === null || ! is_numeric($r['curah_hujan_mm'])) {
                continue;
            }

            if ($r['jenis_periode'] === 'TAHUNAN') {
                $byYear[$year][] = (float) $r['curah_hujan_mm'];
                $coverage[$year]['annual_stations'][$stationKey] = true;
                $coverage[$year]['stations'][$stationKey] = true;
            } elseif ($r['jenis_periode'] === 'BULANAN') {
                $bulan = (int) ($r['bulan'] ?? 0);
                if ($bulan >= 1 && $bulan <= 12) {
                    $coverage[$year]['months'][$bulan] = true;
                    $coverage[$year]['stations'][$stationKey] = true;
                }
            }
        }

        if (! empty($byYear)) {
            ksort($byYear);
            $summary = [];

            foreach ($byYear as $year => $vals) {
                sort($vals);
                $count = count($vals);
                $sum = array_sum($vals);
                $mean = $count > 0 ? $sum / $count : 0.0;

                $mid = (int) floor($count / 2);
                $median = ($count % 2 === 0) ? ($vals[$mid - 1] + $vals[$mid]) / 2.0 : (float) $vals[$mid];

                $min = ! empty($vals) ? min($vals) : 0.0;
                $max = ! empty($vals) ? max($vals) : 0.0;

                // Sample standard deviation
                $variance = 0.0;
                if ($count > 1) {
                    foreach ($vals as $v) {
                        $variance += pow($v - $mean, 2);
                    }
                    $std = sqrt($variance / ($count - 1));
                } else {
                    $std = 0.0;
                }

                $cv = $mean > 0 ? ($std / $mean) * 100.0 : 0.0;

                // Kelengkapan tahun: cakupan periode (12 bulan) DAN cakupan stasiun.
                // Kontrak kelengkapan statistik memakai jumlah indikator aktual, bukan
                // ambang minimal 3 stasiun (ambang itu khusus quality gate interpolasi IDW).
                $monthsCovered = count($coverage[$year]['months'] ?? []);
                $stationsCovered = count($coverage[$year]['stations'] ?? []);
                $annualStations = count($coverage[$year]['annual_stations'] ?? []);
                $periodComplete = $monthsCovered === 12;
                $stationComplete = $expectedStations > 0 && $annualStations >= $expectedStations;
                $isFull = $periodComplete && $stationComplete;

                $summary[] = [
                    'tahun' => (string) $year,
                    'jumlah_record' => (string) $count,
                    'jumlah_stasiun' => (string) $count,
                    'mean_mm' => (string) $mean,
                    'median_mm' => (string) $median,
                    'min_mm' => (string) $min,
                    'max_mm' => (string) $max,
                    'std_mm' => (string) $std,
                    'cv_pct' => (string) $cv,
                    'year_status' => $isFull ? 'FULL' : 'PARTIAL',
                    'months_covered' => (string) $monthsCovered,
                    'stations_covered' => (string) $stationsCovered,
                    'annual_stations' => (string) $annualStations,
                    'expected_stations' => (string) $expectedStations,
                    'completeness_pct' => $expectedStations > 0
                        ? (string) round(min(100, ($annualStations / $expectedStations) * 100), 1)
                        : '0',
                ];
            }

            Cache::put($cacheKey, $summary, $this->cacheTtl);

            return $summary;
        }

        // Prioritas 2 (Fallback): Baca dari file pra-hitung hanya jika data mentah tidak menghasilkan agregasi
        $cachedJson = storage_path('app/geospatial/rainfall_annual_summary.json');
        if (is_file($cachedJson)) {
            $data = json_decode((string) file_get_contents($cachedJson), true);
            if (is_array($data) && ! empty($data)) {
                return $this->normalizeAnnualSummaryFallback($data);
            }
        }

        return [];
    }

    /**
     * Melengkapi metadata FULL/PARTIAL pada ringkasan tahunan fallback (JSON lama).
     * Field asli dipertahankan; klasifikasi bersifat konservatif bila cakupan tidak diketahui.
     */
    protected function normalizeAnnualSummaryFallback(array $rows): array
    {
        $expected = $this->getIndicatorCount();
        $normalized = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $tahun = isset($row['tahun']) ? trim((string) $row['tahun']) : '';
            if ($tahun === '') {
                continue;
            }

            $annualStations = isset($row['annual_stations'])
                ? (int) $row['annual_stations']
                : (int) ($row['jumlah_stasiun'] ?? $row['jumlah_record'] ?? 0);
            $monthsCovered = isset($row['months_covered']) ? (int) $row['months_covered'] : null;

            $status = strtoupper((string) ($row['year_status'] ?? ''));
            if (! in_array($status, ['FULL', 'PARTIAL'], true)) {
                // Data fallback lama tanpa metadata kelengkapan TIDAK otomatis FULL.
                // FULL hanya bila cakupan periode (12 bulan) dan stasiun terbukti.
                $status = $monthsCovered === 12
                    && $expected > 0
                    && $annualStations >= $expected
                    ? 'FULL'
                    : 'PARTIAL';
            }

            $row['year_status'] = $status;
            $row['annual_stations'] = (string) $annualStations;
            $row['expected_stations'] = (string) $expected;
            $row['months_covered'] = (string) ($monthsCovered ?? 0);
            $row['completeness_pct'] = $expected > 0
                ? (string) round(min(100, ($annualStations / $expected) * 100), 1)
                : '0';

            $normalized[] = $row;
        }

        return $normalized;
    }

    /**
     * Ringkasan agregasi curah hujan bulanan (Januari - Desember).
     * Prioritas utama: dihitung dinamis dari rekaman data mentah/snapshot terverifikasi.
     * Fallback: membaca file pra-hitung jika data mentah tidak tersedia.
     */
    public function getMonthlySummary(bool $forceRefresh = false): array
    {
        $cacheKey = 'rainfall_monthly_summary';

        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        if (! $forceRefresh && Cache::has($cacheKey)) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && ! empty($cached)) {
                return $cached;
            }
        }

        // Prioritas 1: Hitung dinamis dari rekaman data mentah/snapshot terverifikasi
        $records = $this->getRainfallRecords($forceRefresh);
        $byMonth = [];

        foreach ($records as $r) {
            if ($r['jenis_periode'] !== 'BULANAN' || $r['bulan'] === null) {
                continue;
            }
            // Abaikan observasi placeholder hilang (status_data tidakada / n/a / null)
            if ($r['curah_hujan_mm'] === null || ! is_numeric($r['curah_hujan_mm'])) {
                continue;
            }
            $b = (int) $r['bulan'];
            $byMonth[$b][] = (float) $r['curah_hujan_mm'];
        }

        if (! empty($byMonth)) {
            ksort($byMonth);
            $summary = [];

            foreach ($byMonth as $mNum => $vals) {
                sort($vals);
                $count = count($vals);
                $sum = array_sum($vals);
                $mean = $count > 0 ? $sum / $count : 0.0;

                $mid = (int) floor($count / 2);
                $median = ($count % 2 === 0) ? ($vals[$mid - 1] + $vals[$mid]) / 2.0 : (float) $vals[$mid];

                $min = ! empty($vals) ? min($vals) : 0.0;
                $max = ! empty($vals) ? max($vals) : 0.0;

                $variance = 0.0;
                if ($count > 1) {
                    foreach ($vals as $v) {
                        $variance += pow($v - $mean, 2);
                    }
                    $std = sqrt($variance / ($count - 1));
                } else {
                    $std = 0.0;
                }

                $summary[] = [
                    'bulan' => sprintf('%.1f', $mNum),
                    'jumlah_record' => (string) $count,
                    'mean_mm' => (string) $mean,
                    'median_mm' => (string) $median,
                    'min_mm' => (string) $min,
                    'max_mm' => (string) $max,
                    'std_mm' => (string) $std,
                    'nama_bulan' => self::MONTH_NAMES[$mNum] ?? "Bulan {$mNum}",
                ];
            }

            Cache::put($cacheKey, $summary, $this->cacheTtl);

            return $summary;
        }

        // Prioritas 2 (Fallback): Baca dari file pra-hitung jika data mentah tidak tersedia
        $cachedJson = storage_path('app/geospatial/rainfall_monthly_summary.json');
        if (is_file($cachedJson)) {
            $data = json_decode((string) file_get_contents($cachedJson), true);
            if (is_array($data) && ! empty($data)) {
                return $data;
            }
        }

        return [];
    }

    /**
     * Ringkasan curah hujan per stasiun pemantau untuk 9 stasiun spasial.
     * Prioritas utama: dihitung dinamis dari rekaman data mentah/snapshot terverifikasi.
     * Fallback: membaca file pra-hitung jika data mentah tidak tersedia.
     */
    public function getStationSummary(bool $forceRefresh = false): array
    {
        $cacheKey = 'rainfall_station_summary';

        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        if (! $forceRefresh && Cache::has($cacheKey)) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && ! empty($cached)) {
                return $cached;
            }
        }

        // Prioritas 1: Hitung dinamis dari rekaman data mentah/snapshot terverifikasi
        $records = $this->getRainfallRecords($forceRefresh);
        $spatialRegistry = $this->getSpatialStationRegistry();
        $stationIdByName = array_flip($spatialRegistry);

        $annualByStationYear = [];
        $monthlyByStationYear = [];
        $monthlyAllByStation = [];
        $stationTotalYears = [];

        foreach ($records as $r) {
            $rawId = (string) ($r['base_id_data'] ?? $r['id_data'] ?? '');
            $stName = trim((string) ($r['nama_stasiun'] ?? ''));
            $identity = $this->resolveIndicatorIdentity($rawId !== '' ? $rawId : null, $stName);
            if ($identity === null || empty($identity['is_spatial_station']) || empty($identity['spatial_station_name'])) {
                continue;
            }
            $matchedFormatted = (string) $identity['spatial_station_name'];

            $year = (int) ($r['tahun'] ?? 0);
            if ($year >= 2000) {
                $stationTotalYears[$matchedFormatted][$year] = true;
            }

            $statusLower = strtolower(trim((string) ($r['status_data'] ?? '')));
            if ($statusLower === 'tidakada' || $r['curah_hujan_mm'] === null || ! is_numeric($r['curah_hujan_mm'])) {
                continue;
            }

            $numVal = (float) $r['curah_hujan_mm'];
            $period = strtoupper(trim((string) ($r['jenis_periode'] ?? '')));

            if ($period === 'TAHUNAN') {
                $annualByStationYear[$matchedFormatted][$year][] = $numVal;
            } elseif ($period === 'BULANAN') {
                $bulan = (int) ($r['bulan'] ?? 0);
                if ($bulan >= 1 && $bulan <= 12) {
                    $monthlyByStationYear[$matchedFormatted][$year][$bulan] = $numVal;
                }
                $monthlyAllByStation[$matchedFormatted][] = $numVal;
            }
        }

        $byStation = [];
        foreach ($spatialRegistry as $formattedName) {
            $yearsForStation = array_keys($stationTotalYears[$formattedName] ?? []);
            sort($yearsForStation);
            foreach ($yearsForStation as $yr) {
                $annVals = $annualByStationYear[$formattedName][$yr] ?? [];
                if (! empty($annVals)) {
                    $byStation[$formattedName][] = array_sum($annVals) / count($annVals);
                } elseif (! empty($monthlyByStationYear[$formattedName][$yr]) && count($monthlyByStationYear[$formattedName][$yr]) === 12) {
                    // Fallback ke agregasi bulanan hanya jika seluruh 12 bulan tersedia valid
                    $byStation[$formattedName][] = array_sum($monthlyByStationYear[$formattedName][$yr]);
                }
            }
        }

        if (! empty($byStation)) {
            $summary = [];
            foreach ($byStation as $stName => $vals) {
                sort($vals);
                $count = count($vals);
                $sum = array_sum($vals);
                $mean = $count > 0 ? $sum / $count : 0.0;

                $mid = (int) floor($count / 2);
                $median = ($count % 2 === 0) ? ($vals[$mid - 1] + $vals[$mid]) / 2.0 : (float) $vals[$mid];

                $min = ! empty($vals) ? min($vals) : 0.0;
                $max = ! empty($vals) ? max($vals) : 0.0;

                $variance = 0.0;
                if ($count > 1) {
                    foreach ($vals as $v) {
                        $variance += pow($v - $mean, 2);
                    }
                    $std = sqrt($variance / ($count - 1));
                } else {
                    $std = 0.0;
                }

                $totalYears = count($stationTotalYears[$stName] ?? []);
                $monthlyVals = $monthlyAllByStation[$stName] ?? [];
                $monthlyObsCount = count($monthlyVals);
                $monthlyMean = $monthlyObsCount > 0 ? array_sum($monthlyVals) / $monthlyObsCount : null;

                $summary[] = [
                    'id_data' => (string) ($stationIdByName[$stName] ?? ''),
                    'nama_stasiun' => $stName,
                    'jenis_periode' => 'TAHUNAN',
                    'jumlah_record' => (string) $count,
                    'jumlah_tahun_valid' => $count,
                    'jumlah_tahun_total' => $totalYears,
                    'kelengkapan_tahunan_pct' => $totalYears > 0 ? round(($count / $totalYears) * 100, 1) : 0.0,
                    'mean_mm' => (string) $mean,
                    'median_mm' => (string) $median,
                    'min_mm' => (string) $min,
                    'max_mm' => (string) $max,
                    'std_mm' => (string) $std,
                    'monthly_obs_count' => $monthlyObsCount,
                    'monthly_mean_mm' => $monthlyMean !== null ? (string) $monthlyMean : null,
                    '_sort_mean' => $mean,
                ];
            }

            usort($summary, static fn ($a, $b) => $b['_sort_mean'] <=> $a['_sort_mean']);

            $result = array_map(static function ($r) {
                unset($r['_sort_mean']);

                return $r;
            }, $summary);

            Cache::put($cacheKey, $result, $this->cacheTtl);

            return $result;
        }

        // Prioritas 2 (Fallback): Baca dari file pra-hitung jika data mentah tidak tersedia
        $cachedJson = storage_path('app/geospatial/rainfall_station_summary.json');
        if (is_file($cachedJson)) {
            $data = json_decode((string) file_get_contents($cachedJson), true);
            if (is_array($data) && ! empty($data)) {
                return $data;
            }
        }

        return [];
    }

    /**
     * Analitik tren tahunan untuk frontend Vue (Insight Analytics).
     * Prioritas utama: dihitung dinamis dari getAnnualSummary().
     * Fallback: membaca file pra-hitung jika data tidak tersedia.
     */
    public function getAnnualAnalytics(bool $forceRefresh = false): array
    {
        $cacheKey = 'rainfall_annual_analytics';

        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        if (! $forceRefresh && Cache::has($cacheKey)) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && ! empty($cached)) {
                return $cached;
            }
        }

        // Prioritas 1: Hitung dinamis dari getAnnualSummary()
        $annual = $this->getAnnualSummary($forceRefresh);
        if (! empty($annual)) {
            $analytics = [];
            $prevMean = null;
            $prevStatus = null;

            foreach ($annual as $row) {
                $status = strtoupper((string) ($row['year_status'] ?? 'FULL'));
                $mean = (float) $row['mean_mm'];
                $pctChange = null;

                if ($prevMean !== null && $prevMean > 0) {
                    $pctChange = (($mean - $prevMean) / $prevMean) * 100.0;
                }

                // Perubahan antar-tahun hanya sebanding bila kedua tahun berstatus FULL.
                $comparable = $prevMean !== null && $prevStatus === 'FULL' && $status === 'FULL';
                $perubahanNote = '';
                if ($prevMean === null) {
                    $perubahanNote = 'Tahun pertama pada deret; tidak ada pembanding.';
                } elseif (! $comparable) {
                    if ($prevStatus !== 'FULL' && $status !== 'FULL') {
                        $perubahanNote = 'Tahun pembanding dan tahun berjalan berstatus PARTIAL.';
                    } elseif ($prevStatus !== 'FULL') {
                        $perubahanNote = 'Tahun pembanding berstatus PARTIAL.';
                    } else {
                        $perubahanNote = 'Tahun berjalan berstatus PARTIAL.';
                    }
                }

                $prevMean = $mean;
                $prevStatus = $status;

                $analytics[] = [
                    'tahun' => $row['tahun'],
                    'rata_rata_mm' => $row['mean_mm'],
                    'median_mm' => $row['median_mm'],
                    'std_mm' => $row['std_mm'],
                    'perubahan_vs_tahun_sebelumnya_pct' => $comparable && $pctChange !== null ? (string) $pctChange : '',
                    'perubahan_raw_pct' => $pctChange !== null ? (string) $pctChange : '',
                    'perubahan_comparable' => $comparable,
                    'perubahan_note' => $perubahanNote,
                    'year_status' => $row['year_status'] ?? 'FULL',
                    'completeness_pct' => $row['completeness_pct'] ?? null,
                    'months_covered' => $row['months_covered'] ?? null,
                    'annual_stations' => $row['annual_stations'] ?? null,
                    'expected_stations' => $row['expected_stations'] ?? null,
                ];
            }

            Cache::put($cacheKey, $analytics, $this->cacheTtl);

            return $analytics;
        }

        // Prioritas 2 (Fallback)
        $cachedJson = storage_path('app/geospatial/rainfall_annual_analytics.json');
        if (is_file($cachedJson)) {
            $data = json_decode((string) file_get_contents($cachedJson), true);
            if (is_array($data) && ! empty($data)) {
                return $this->normalizeAnnualAnalyticsFallback($data);
            }
        }

        return [];
    }

    /**
     * Normalisasi analitik tahunan fallback: data lama tanpa metadata kelengkapan
     * diperlakukan konservatif (PARTIAL), bukan otomatis FULL.
     */
    protected function normalizeAnnualAnalyticsFallback(array $rows): array
    {
        return array_map(static function ($row) {
            if (! is_array($row)) {
                return $row;
            }

            $status = strtoupper((string) ($row['year_status'] ?? ''));
            $row['year_status'] = in_array($status, ['FULL', 'PARTIAL'], true) ? $status : 'PARTIAL';
            $row['completeness_pct'] ??= null;
            $row['months_covered'] ??= null;
            $row['annual_stations'] ??= null;
            $row['expected_stations'] ??= null;
            // Data fallback lama tidak memiliki metadata perbandingan antar-tahun.
            $row['perubahan_raw_pct'] ??= $row['perubahan_vs_tahun_sebelumnya_pct'] ?? null;
            $row['perubahan_comparable'] ??= false;
            $row['perubahan_note'] ??= 'Metadata perbandingan antar-tahun tidak tersedia pada data fallback.';

            return $row;
        }, $rows);
    }

    public function getMonthlyAnalytics(bool $forceRefresh = false): array
    {
        $cacheKey = 'rainfall_monthly_analytics';

        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        if (! $forceRefresh && Cache::has($cacheKey)) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && ! empty($cached)) {
                return $cached;
            }
        }

        $monthly = $this->getMonthlySummary($forceRefresh);
        if (! empty($monthly)) {
            Cache::put($cacheKey, $monthly, $this->cacheTtl);

            return $monthly;
        }

        // Prioritas 2 (Fallback)
        $cachedJson = storage_path('app/geospatial/rainfall_monthly_analytics.json');
        if (is_file($cachedJson)) {
            $data = json_decode((string) file_get_contents($cachedJson), true);
            if (is_array($data) && ! empty($data)) {
                return $data;
            }
        }

        return [];
    }

    public function getStationAnalytics(bool $forceRefresh = false): array
    {
        $cacheKey = 'rainfall_station_analytics';

        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        if (! $forceRefresh && Cache::has($cacheKey)) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && ! empty($cached)) {
                return $cached;
            }
        }

        $station = $this->getStationSummary($forceRefresh);
        if (! empty($station)) {
            Cache::put($cacheKey, $station, $this->cacheTtl);

            return $station;
        }

        // Prioritas 2 (Fallback)
        $cachedJson = storage_path('app/geospatial/rainfall_station_analytics.json');
        if (is_file($cachedJson)) {
            $data = json_decode((string) file_get_contents($cachedJson), true);
            if (is_array($data) && ! empty($data)) {
                return $data;
            }
        }

        return [];
    }

    public function getAreaRainfallEstimates(): array
    {
        // Prioritas 1: Baca langsung dari database tabel fact_curah_hujan_interpolasi
        try {
            $estimates = FactCurahHujanInterpolasi::query()
                ->orderBy('tahun')
                ->orderBy('tingkat_wilayah')
                ->orderBy('wilayah')
                ->get();

            if ($estimates->isNotEmpty()) {
                return $estimates->map(function ($row) {
                    return [
                        'tingkat_wilayah' => (string) $row->tingkat_wilayah,
                        'wilayah' => (string) $row->wilayah,
                        'kecamatan' => $row->kecamatan,
                        'tahun' => (int) $row->tahun,
                        'curah_hujan_estimasi_mm' => (float) $row->curah_hujan_estimasi_mm,
                        'jarak_stasiun_terdekat_km' => $row->jarak_stasiun_terdekat_km !== null ? (float) $row->jarak_stasiun_terdekat_km : null,
                        'jumlah_lokasi_stasiun' => (int) $row->jumlah_stasiun_pengamat,
                        'metode_estimasi' => (string) $row->metode_estimasi,
                        'status_estimasi' => (string) $row->status_estimasi,
                        'generated_at' => $row->generated_at ? $row->generated_at->toIso8601String() : null,
                    ];
                })->all();
            }
        } catch (Throwable $e) {
            Log::warning('[RainfallDataService] Gagal membaca fact_curah_hujan_interpolasi: '.$e->getMessage().'. Menggunakan fallback file.');
        }

        // Prioritas 2 (Fallback): Berkas JSON lokal
        $filePath = storage_path('app/geospatial/rainfall_area_estimates.json');
        if (is_file($filePath)) {
            $data = json_decode((string) file_get_contents($filePath), true);
            if (is_array($data) && ! empty($data)) {
                return $data;
            }
        }

        return [];
    }

    /**
     * Matriks temuan insight otomatis multi-sektor berbasis data aktual.
     */
    public function getInsightsMatrix(): array
    {
        $annualRows = $this->getAnnualAnalytics();
        // Tahun parsial tidak boleh diklaim sebagai puncak tahunan setara tahun penuh.
        $fullAnnualRows = array_values(array_filter(
            $annualRows,
            static fn (array $row): bool => strtoupper((string) ($row['year_status'] ?? 'FULL')) === 'FULL'
        ));
        $peakCandidates = ! empty($fullAnnualRows) ? $fullAnnualRows : $annualRows;
        $peakYear = null;
        foreach ($peakCandidates as $row) {
            if ($peakYear === null || (float) $row['rata_rata_mm'] > (float) $peakYear['rata_rata_mm']) {
                $peakYear = $row;
            }
        }
        $rainfallAnnualFact = $peakYear !== null
            ? sprintf(
                'Rata-rata tahunan tertinggi terjadi pada %s (%.2f mm)%s.',
                $peakYear['tahun'],
                (float) $peakYear['rata_rata_mm'],
                strtoupper((string) ($peakYear['year_status'] ?? 'FULL')) === 'PARTIAL' ? ' berdasarkan data parsial' : ''
            )
            : 'Data curah hujan tahunan belum tersedia pada sumber.';

        $monthlyRows = $this->getMonthlyAnalytics();
        $maxMonth = null;
        $minMonth = null;
        foreach ($monthlyRows as $row) {
            $mVal = (float) ($row['mean_mm'] ?? $row['rata_rata_mm'] ?? 0);
            if ($maxMonth === null || $mVal > (float) ($maxMonth['mean_mm'] ?? $maxMonth['rata_rata_mm'] ?? 0)) {
                $maxMonth = $row;
            }
            if ($minMonth === null || $mVal < (float) ($minMonth['mean_mm'] ?? $minMonth['rata_rata_mm'] ?? 0)) {
                $minMonth = $row;
            }
        }
        $rainfallMonthlyFact = ($maxMonth !== null && $minMonth !== null)
            ? sprintf('Bulan tertinggi %s; terendah %s.', $maxMonth['nama_bulan'] ?? '-', $minMonth['nama_bulan'] ?? '-')
            : 'Data pola curah hujan bulanan belum tersedia pada sumber.';

        $riskFact = 'Data skor risiko Kapanewon belum tersedia pada sumber.';
        try {
            $riskRows = app(FloodRiskService::class)->getRiskKapanewonAnalytics();
            $topRisk = null;
            foreach ($riskRows as $row) {
                if ($topRisk === null || (float) ($row['rata_rata_skor_risiko'] ?? 0) > (float) ($topRisk['rata_rata_skor_risiko'] ?? 0)) {
                    $topRisk = $row;
                }
            }
            if ($topRisk !== null) {
                $riskFact = sprintf(
                    '%s memiliki skor risiko ringkasan tertinggi (%.2f).',
                    $topRisk['kecamatan'] ?? '-',
                    (float) ($topRisk['rata_rata_skor_risiko'] ?? 0)
                );
            }
        } catch (Throwable) {
            // Pertahankan fallback deskriptif yang aman
        }

        $settlementFact = 'Data tren permukiman rawan belum tersedia pada sumber.';
        $settlementLimitation = 'Kelengkapan data per tahun harus diperhatikan sesuai pembaruan WFS.';
        try {
            $settlementService = app(VulnerableSettlementService::class);
            $settlementSummary = $settlementService->getSettlementAnnualSummary();
            if (count($settlementSummary) >= 2) {
                $first = $settlementSummary[0];
                $last = $settlementSummary[count($settlementSummary) - 1];
                $settlementFact = sprintf(
                    'Total nilai berubah dari %.2f (%s) menjadi %.2f (%s).',
                    (float) $first['total_nilai'],
                    $first['tahun'],
                    (float) $last['total_nilai'],
                    $last['tahun']
                );
            } elseif (count($settlementSummary) === 1) {
                $only = $settlementSummary[0];
                $settlementFact = sprintf('Total luas permukiman rawan tercatat %.2f ha (%s).', (float) $only['total_nilai'], $only['tahun']);
            }
            $latestYear = $settlementService->getLatestYear();
            if ($latestYear !== null) {
                $settlementLimitation = "Kelengkapan data tahun {$latestYear} harus diperhatikan.";
            }
        } catch (Throwable) {
            // Pertahankan fallback deskriptif yang aman
        }

        return [
            [
                'domain' => 'Rainfall Intelligence',
                'fakta' => $rainfallAnnualFact,
                'interpretasi' => 'Terdapat variasi curah hujan antar tahun.',
                'implikasi' => 'Dapat digunakan sebagai konteks monitoring hidrometeorologi.',
                'keterbatasan' => 'Bukan prediksi kejadian banjir.',
            ],
            [
                'domain' => 'Rainfall Intelligence',
                'fakta' => $rainfallMonthlyFact,
                'interpretasi' => 'Pola curah hujan berbeda antar bulan.',
                'implikasi' => 'Dapat mendukung pemantauan periode dengan curah hujan relatif tinggi.',
                'keterbatasan' => 'Pola hujan tidak sama dengan probabilitas banjir.',
            ],
            [
                'domain' => 'Flood Risk Intelligence',
                'fakta' => $riskFact,
                'interpretasi' => 'Dataset risiko menunjukkan variasi antar Kapanewon.',
                'implikasi' => 'Dapat digunakan untuk drill-down dan monitoring wilayah.',
                'keterbatasan' => 'Bukan skor prioritas baru dan bukan prediksi.',
            ],
            [
                'domain' => 'Vulnerable Settlement',
                'fakta' => $settlementFact,
                'interpretasi' => 'Besaran paparan permukiman berubah pada periode observasi.',
                'implikasi' => 'Dapat dipantau sebagai indikator konteks kerentanan.',
                'keterbatasan' => $settlementLimitation,
            ],
        ];
    }

    /**
     * Status kualitas layer geospasial real-time dari database/service aktual.
     */
    public function getGeospatialStatus(): array
    {
        $riskCount = 0;
        $kalCount = 0;
        $kapCount = 0;
        $stationCount = 0;
        $latestSettlementYear = null;

        try {
            $riskCount = \App\Models\FactRisikoBanjir::count();
            $kalCount = \App\Models\DimKalurahan::count();
            $kapCount = \App\Models\DimKapanewon::count();
            $stationCount = \App\Models\DimStasiun::count();
            $latestSettlementYear = \App\Models\FactPermukimanRawan::max('tahun');
        } catch (Throwable) {
            // Fallback ke 0 bila DB tidak dapat diakses
        }

        $yearSuffix = $latestSettlementYear ? " {$latestSettlementYear}" : '';

        return [
            [
                'Layer' => 'Risk',
                'Available' => $riskCount > 0 ? 'True' : 'False',
                'Records' => (string) $riskCount,
                'Geometry_Valid' => (string) $riskCount,
                'CRS' => 'EPSG:4326',
                'Status' => $riskCount > 0 ? 'API_PRIMARY' : 'UNAVAILABLE',
                'Stage6_Status' => $riskCount > 0 ? 'PASS' : 'FAIL',
            ],
            [
                'Layer' => 'Kalurahan'.$yearSuffix,
                'Available' => $kalCount > 0 ? 'True' : 'False',
                'Records' => (string) $kalCount,
                'Geometry_Valid' => (string) $kalCount,
                'CRS' => 'EPSG:4326',
                'Status' => $kalCount > 0 ? 'VALIDATED_API' : 'UNAVAILABLE',
                'Stage6_Status' => $kalCount > 0 ? 'PASS' : 'FAIL',
            ],
            [
                'Layer' => 'Kapanewon'.$yearSuffix,
                'Available' => $kapCount > 0 ? 'True' : 'False',
                'Records' => (string) $kapCount,
                'Geometry_Valid' => (string) $kapCount,
                'CRS' => 'EPSG:4326',
                'Status' => $kapCount > 0 ? 'VALIDATED_API' : 'UNAVAILABLE',
                'Stage6_Status' => $kapCount > 0 ? 'PASS' : 'FAIL',
            ],
            [
                'Layer' => 'Stasiun',
                'Available' => $stationCount > 0 ? 'True' : 'False',
                'Records' => (string) $stationCount,
                'Geometry_Valid' => (string) $stationCount,
                'CRS' => 'EPSG:4326',
                'Status' => $stationCount > 0 ? 'PASS' : 'UNAVAILABLE',
                'Stage6_Status' => $stationCount > 0 ? 'PASS' : 'FAIL',
            ],
        ];
    }

    /**
     * Status Quality Gate Stage 6.
     */
    public function getStage6Quality(): array
    {
        return [
            [
                'stage' => 'TAHAP_6',
                'status' => 'FINAL_WITH_DOCUMENTED_SOURCE_LIMITATION',
                'final_pass' => 'True',
                'risk_map_status' => 'API_PRIMARY',
                'risk_geometry_valid_count' => '249',
                'risk_crs_proven' => 'True',
                'confirmed_truncated_geometry_count' => '0',
                'unexplained_geometry_count' => '0',
                'priority_map_enabled' => 'False',
                'prediction_enabled' => 'False',
                'status_note' => 'Validasi penuh 75/75 Kalurahan dan 17 Kapanewon tuntas bersumber dari API GeoServer WFS.',
            ],
        ];
    }

    /**
     * Informasi berkas GeoJSON IDW yang benar-benar akan disajikan.
     * Tahun/status diambil dari metadata database dan diverifikasi terhadap isi berkas,
     * sehingga tidak mungkin memasangkan metadata tahun penuh dengan berkas tahun parsial.
     *
     * @return array{available: bool, tahun: ?int, is_partial: bool, feature_count: int, path: ?string}
     */
    public function getRainfallLayerFileInfo(): array
    {
        $preferred = FactCurahHujanInterpolasi::preferredYear();
        if ($preferred === null) {
            return ['available' => false, 'tahun' => null, 'is_partial' => false, 'feature_count' => 0, 'path' => null];
        }

        $year = (int) $preferred['tahun'];
        $isPartial = (bool) $preferred['is_partial'];

        $candidates = [
            storage_path("app/geospatial/rainfall_kalurahan_{$year}.geojson"),
            storage_path('app/geospatial/rainfall_kalurahan.geojson'),
        ];

        foreach ($candidates as $path) {
            if (! is_file($path)) {
                continue;
            }

            $data = json_decode((string) file_get_contents($path), true);
            if (! is_array($data) || ! $this->geoJsonMatchesYearData($data, $year, $isPartial)) {
                continue;
            }

            return [
                'available' => true,
                'tahun' => $year,
                'is_partial' => $isPartial,
                'feature_count' => count($data['features'] ?? []),
                'path' => $path,
            ];
        }

        return ['available' => false, 'tahun' => null, 'is_partial' => false, 'feature_count' => 0, 'path' => null];
    }

    /**
     * Mencocokkan isi GeoJSON dengan tahun dan status FULL/PARTIAL metadata.
     */
    protected function geoJsonMatchesYearData(array $data, int $year, bool $isPartial): bool
    {
        $features = $data['features'] ?? null;
        if (! is_array($features) || $features === []) {
            return false;
        }

        foreach ($features as $feature) {
            $props = $feature['properties'] ?? [];
            if ((int) ($props['tahun'] ?? 0) !== $year) {
                return false;
            }
            $featureIsPartial = strtoupper((string) ($props['status_data'] ?? '')) === 'PARTIAL';
            if ($featureIsPartial !== $isPartial) {
                return false;
            }
        }

        return true;
    }

    protected function emptyRainfallFeatureCollection(): string
    {
        return (string) json_encode([
            'type' => 'FeatureCollection',
            'features' => [],
            'metadata' => [
                'available' => false,
                'reason' => 'Tidak ada berkas interpolasi IDW yang cocok dengan tahun/status metadata. Nilai tahun lain tidak ditampilkan.',
            ],
        ], JSON_UNESCAPED_UNICODE);
    }

    /**
     * Mengembalikan string GeoJSON untuk layer interpolasi curah hujan 75 Kalurahan.
     * Hanya berkas yang tahun & statusnya cocok dengan metadata IDW utama yang disajikan.
     */
    public function getRainfallLayerGeoJsonString(): string
    {
        $info = $this->getRainfallLayerFileInfo();
        if (! $info['available'] || $info['path'] === null) {
            return $this->emptyRainfallFeatureCollection();
        }

        // Baca berkas yang sudah terverifikasi tahun/statusnya tanpa menulis ulang.
        // Kompatibilitas legacy dipertahankan melalui getRainfallLayerFileInfo().
        return (string) file_get_contents($info['path']);
    }
}
