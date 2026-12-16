<?php

namespace App\Http\Controllers;

use App\Services\AppCycleSyncService;
use App\Services\DataSourceMetadataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Kendali pembaruan data manual dan statusnya.
 * Tidak melakukan sinkronisasi langsung: pekerjaan dijalankan oleh UpdateDataJob.
 */
class DataSourceController extends Controller
{
    public function __construct(
        protected ?AppCycleSyncService $cycleService = null,
        protected ?DataSourceMetadataService $metadataService = null
    ) {
        $this->cycleService ??= app(AppCycleSyncService::class);
        $this->metadataService ??= app(DataSourceMetadataService::class);
    }

    /**
     * POST /api/data-sources/update
     */
    public function update(Request $request): JsonResponse
    {
        $token = (string) config('bantul.manual_update_token', '');
        if ($token !== '' && ! hash_equals($token, (string) $request->header('X-Update-Token', ''))) {
            return response()->json(['message' => 'Akses ditolak: token pembaruan tidak valid.'], 401);
        }

        $validated = $request->validate([
            'sources' => ['sometimes', 'array', 'min:1'],
            'sources.*' => ['string', 'in:rainfall,wfs'],
        ]);

        $sources = array_values(array_unique($validated['sources'] ?? ['rainfall', 'wfs']));
        $result = $this->cycleService->startManualUpdate($sources, 'MANUAL_BUTTON');

        if (! empty($result['started'])) {
            return response()->json($result, 202);
        }

        if (($result['reason'] ?? '') === 'COOLDOWN_ACTIVE') {
            return response()
                ->json($result, 429)
                ->header('Retry-After', (string) max(0, (int) ($result['remaining_seconds'] ?? 0)));
        }

        $statusCode = ($result['reason'] ?? '') === 'LOCK_ACTIVE' ? 409 : 503;

        return response()->json($result, $statusCode);
    }

    /**
     * GET /api/data-sources/status
     */
    public function status(): JsonResponse
    {
        $this->cycleService->reconcileStaleCycles();

        return response()->json([
            'server_time' => now()->toIso8601String(),
            'updateWindow' => $this->cycleService->getUpdateWindow(),
            'cycle' => $this->cycleService->getLatestCycleRecord(),
            'sources' => $this->metadataService->getAll(),
        ]);
    }
}
