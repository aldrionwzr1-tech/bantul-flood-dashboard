<?php

namespace App\Services;

use App\Models\UpdateNews;
use Carbon\Carbon;
use Throwable;

/**
 * Aturan publikasi berita pembaruan data.
 *
 * - SUCCESS + perubahan terverifikasi -> berita.
 * - SUCCESS tanpa perubahan -> tidak ada berita.
 * - PARTIAL -> hanya jika ada perubahan terverifikasi dari sumber yang berhasil.
 * - FAILED -> tidak pernah ada berita keberhasilan.
 * - Idempoten per cycle_id (unique constraint).
 */
class UpdateNewsService
{
    /**
     * @param  array{rainfall?: ?array, wfs?: ?array, idw?: ?array}  $changes
     */
    public function publish(string $cycleId, string $cycleStatus, array $changes, ?string $completedAt = null): ?UpdateNews
    {
        $status = strtoupper($cycleStatus);
        if (! in_array($status, ['SUCCESS', 'PARTIAL'], true)) {
            return null;
        }

        $rainfall = $changes['rainfall'] ?? null;
        $wfs = $changes['wfs'] ?? null;
        $idw = $changes['idw'] ?? null;

        $rainfallChanged = (int) ($rainfall['count'] ?? 0) > 0;
        $wfsChanged = (int) ($wfs['total'] ?? 0) > 0;
        $idwChanged = (bool) ($idw['changed'] ?? false);

        if (! $rainfallChanged && ! $wfsChanged && ! $idwChanged) {
            return null;
        }

        $isPartial = $status === 'PARTIAL';
        $sources = [];
        if ($rainfallChanged) {
            $sources[] = 'Curah Hujan';
        }
        if ($wfsChanged) {
            $sources[] = 'WFS';
        }
        if ($idwChanged) {
            $sources[] = 'IDW';
        }

        $title = ($isPartial ? 'Pembaruan Data Sebagian' : 'Pembaruan Data Berhasil')
            .': '.implode(', ', $sources);
        $summary = $isPartial
            ? 'Sebagian sumber berhasil diperbarui dan terverifikasi. Sumber yang gagal tidak diklaim berhasil.'
            : 'Data berhasil diperbarui dari sumber resmi.';

        try {
            $completed = $completedAt !== null
                ? Carbon::parse($completedAt, config('app.timezone'))
                : now();

            return UpdateNews::query()->updateOrCreate(
                ['cycle_id' => $cycleId],
                [
                    'status' => $status,
                    'is_partial' => $isPartial,
                    'completed_at' => $completed,
                    'published_at' => now(),
                    'title' => $title,
                    'summary' => $summary,
                    'rainfall_changed' => $rainfallChanged,
                    'wfs_changed' => $wfsChanged,
                    'idw_changed' => $idwChanged,
                    'details' => $changes,
                ]
            );
        } catch (Throwable $e) {
            \Illuminate\Support\Facades\Log::channel('satu_data_sync')
                ->warning('[UpdateNewsService] Gagal menyimpan berita: '.$e->getMessage());

            return null;
        }
    }
}
