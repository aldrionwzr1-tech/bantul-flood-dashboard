<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * DataQualityMonitorService — Layanan pemantauan dan komparasi kualitas dataset curah hujan.
 *
 * Membandingkan payload sinkronisasi baru terhadap snapshot sebelumnya untuk mendeteksi:
 * 1. Fluktuasi drastis jumlah record (delta count & percentage)
 * 2. Cakupan periode tahun (tahun baru ditambahkan atau tahun historis hilang)
 * 3. Proporsi dan jumlah missing values ('n/a', 'tidakada', null, '-')
 * 4. Perubahan struktur atribut / skema kolom
 * 5. Anomali nilai ekstrem atau inkonsistensi data
 */
class DataQualityMonitorService
{
    protected string $historyFilePath;

    public function __construct(?string $historyFilePath = null)
    {
        $this->historyFilePath = $historyFilePath ?? storage_path('app/rainfall_monitoring_history.json');
    }

    /**
     * Bandingkan payload baru terhadap snapshot file yang sudah ada di storage.
     *
     * @param  string      $idData           ID indikator (misal '1.03.0008')
     * @param  array       $newPayload       Payload JSON yang baru diterima dari API
     * @param  string|null $existingFilePath Lokasi file snapshot lama (jika ada)
     * @return array
     */
    public function compareSnapshots(string $idData, array $newPayload, ?string $existingFilePath = null): array
    {
        $newRecords = $this->extractRecords($newPayload);
        $oldRecords = [];

        if ($existingFilePath && is_file($existingFilePath)) {
            $oldContent = @file_get_contents($existingFilePath);
            if ($oldContent) {
                $oldJson = json_decode($oldContent, true);
                if (is_array($oldJson)) {
                    $oldRecords = $this->extractRecords($oldJson);
                }
            }
        }

        $newCount = count($newRecords);
        $oldCount = count($oldRecords);
        $deltaCount = $newCount - $oldCount;
        $deltaPct = $oldCount > 0 ? round(($deltaCount / $oldCount) * 100, 2) : 0.0;

        // Analisis tahun
        $newYears = $this->extractYears($newRecords);
        $oldYears = $this->extractYears($oldRecords);
        $yearsAdded = array_values(array_diff($newYears, $oldYears));
        $yearsRemoved = array_values(array_diff($oldYears, $newYears));

        // Analisis missing value
        $newMissing = $this->countMissingValues($newRecords);
        $oldMissing = $this->countMissingValues($oldRecords);

        // Analisis skema kolom
        $schemaChanged = false;
        $schemaDiffNote = null;
        if (! empty($oldRecords) && ! empty($newRecords)) {
            $oldKeys = array_keys($oldRecords[0]);
            $newKeys = array_keys($newRecords[0]);
            sort($oldKeys);
            sort($newKeys);
            if ($oldKeys !== $newKeys) {
                $schemaChanged = true;
                $schemaDiffNote = 'Perubahan atribut: lama=['.implode(', ', $oldKeys).'] vs baru=['.implode(', ', $newKeys).']';
            }
        }

        // Evaluasi anomali cerdas (evaluatif, bukan sekadar error)
        $anomalies = [];
        $warnings = [];

        // Penurunan record > 20%
        if ($oldCount > 0 && $deltaPct < -20.0) {
            $anomalies[] = "Penurunan jumlah record signifikan sebesar {$deltaPct}% ({$oldCount} -> {$newCount})";
        }

        // Hilangnya tahun historis yang sebelumnya ada
        if (! empty($yearsRemoved)) {
            $anomalies[] = 'Tahun historis sebelumnya hilang dari payload: '.implode(', ', $yearsRemoved);
        }

        // Missing values meningkat signifikan
        if ($newCount > 0 && ($newMissing / $newCount) > 0.4) {
            $warnings[] = sprintf('Tingkat missing values tinggi: %d dari %d record (%.1f%%)', $newMissing, $newCount, ($newMissing / $newCount) * 100);
        }

        if ($schemaChanged) {
            $warnings[] = $schemaDiffNote;
        }

        $anomalyDetected = ! empty($anomalies);

        $comparison = [
            'id_data'                 => $idData,
            'timestamp'               => now()->toIso8601String(),
            'record_count_new'        => $newCount,
            'record_count_old'        => $oldCount,
            'record_count_delta'      => $deltaCount,
            'record_count_delta_pct'  => $deltaPct,
            'missing_value_count_new' => $newMissing,
            'missing_value_count_old' => $oldMissing,
            'years_new'               => $newYears,
            'years_old'               => $oldYears,
            'years_added'             => $yearsAdded,
            'years_removed'           => $yearsRemoved,
            'schema_changed'          => $schemaChanged,
            'anomaly_detected'        => $anomalyDetected,
            'anomalies'               => $anomalies,
            'warnings'                => $warnings,
        ];

        // Simpan ke riwayat monitoring
        $this->recordToHistory($comparison);

        return $comparison;
    }

    /**
     * Ekstrak deretan item value dari struktur respons API Satu Data.
     */
    public function extractRecords(array $payload): array
    {
        $records = [];
        $results = $payload['data']['result'] ?? [];
        if (! is_array($results)) {
            return $records;
        }

        foreach ($results as $item) {
            if (! is_array($item)) {
                continue;
            }
            $values = $item['value'] ?? [];
            if (! is_array($values)) {
                continue;
            }
            foreach ($values as $val) {
                if (is_array($val)) {
                    $records[] = $val;
                }
            }
        }

        return $records;
    }

    /**
     * Dapatkan daftar tahun unik yang diurutkan.
     */
    public function extractYears(array $records): array
    {
        $years = [];
        foreach ($records as $r) {
            if (isset($r['year'])) {
                $years[] = (int) $r['year'];
            }
        }
        $years = array_unique($years);
        sort($years);

        return $years;
    }

    /**
     * Hitung jumlah missing values ('n/a', 'tidakada', null, '', '-').
     */
    public function countMissingValues(array $records): array|int
    {
        $missingCount = 0;
        foreach ($records as $r) {
            $val = $r['value'] ?? null;
            if ($val === null || $val === '') {
                $missingCount++;
                continue;
            }
            if (is_string($val)) {
                $trimmed = strtolower(trim($val));
                if (in_array($trimmed, ['n/a', 'na', 'tidakada', 'tidak ada', '-', 'null'], true)) {
                    $missingCount++;
                }
            }
        }

        return $missingCount;
    }

    /**
     * Simpan ringkasan perbandingan ke file rainfall_monitoring_history.json.
     */
    protected function recordToHistory(array $comparison): void
    {
        try {
            $history = [];
            if (is_file($this->historyFilePath)) {
                $content = @file_get_contents($this->historyFilePath);
                if ($content) {
                    $decoded = json_decode($content, true);
                    if (is_array($decoded)) {
                        $history = $decoded;
                    }
                }
            }

            $history['last_updated'] = now()->toIso8601String();
            if (! isset($history['indicators']) || ! is_array($history['indicators'])) {
                $history['indicators'] = [];
            }

            // Simpan snapshot perbandingan terakhir per indikator
            $history['indicators'][$comparison['id_data']] = [
                'timestamp'        => $comparison['timestamp'],
                'record_count_new' => $comparison['record_count_new'],
                'record_count_old' => $comparison['record_count_old'],
                'delta_count'      => $comparison['record_count_delta'],
                'delta_pct'        => $comparison['record_count_delta_pct'],
                'missing_count'    => $comparison['missing_value_count_new'],
                'anomaly_detected' => $comparison['anomaly_detected'],
                'anomalies'        => $comparison['anomalies'],
                'warnings'         => $comparison['warnings'],
            ];

            @file_put_contents(
                $this->historyFilePath,
                json_encode($history, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
            );
        } catch (Throwable $e) {
            Log::channel('satu_data_sync')->warning('Gagal memperbarui file riwayat monitoring: '.$e->getMessage());
        }
    }

    /**
     * Baca ringkasan riwayat monitoring.
     */
    public function getMonitoringSummary(): ?array
    {
        if (! is_file($this->historyFilePath)) {
            return null;
        }

        try {
            $content = @file_get_contents($this->historyFilePath);
            if (! $content) {
                return null;
            }

            return json_decode($content, true);
        } catch (Throwable) {
            return null;
        }
    }
}

