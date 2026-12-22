<?php

namespace App\Http\Controllers;

use App\Services\RainfallKalurahanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Endpoint baru peta curah hujan per Kalurahan (observasi stasiun resmi).
 * Terpisah dari endpoint layer IDW lama yang sudah didekomisioning.
 */
class RainfallKalurahanController extends Controller
{
    public function index(Request $request, RainfallKalurahanService $service): JsonResponse
    {
        $validated = $request->validate([
            'tahun' => [
                'nullable',
                'integer',
                'between:'.RainfallKalurahanService::TAHUN_MIN.','.RainfallKalurahanService::TAHUN_MAX,
            ],
        ]);

        $tahun = $validated['tahun'] ?? null;

        // Tanpa parameter tahun: kontrak multi-tahun (dipakai layer peta Beranda).
        if ($tahun === null) {
            return response()->json($service->buildMultiYearFeatureCollection());
        }

        // Parameter tahun dipertahankan sebagai jalur kompatibilitas per tahun.
        return response()->json($service->buildFeatureCollection((int) $tahun));
    }

    public function meta(RainfallKalurahanService $service): JsonResponse
    {
        return response()->json($service->buildMetadata());
    }
}
