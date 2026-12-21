<?php

namespace App\Http\Controllers;

use App\Models\UpdateNews;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Riwayat berita pembaruan data (terbaru lebih dahulu).
 */
class UpdateNewsController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $limit = min(50, max(1, (int) $request->query('limit', 10)));
        $offset = max(0, (int) $request->query('offset', 0));

        $query = UpdateNews::query()
            ->orderByDesc('completed_at')
            ->orderByDesc('id');

        $total = (clone $query)->count();
        $items = $query->offset($offset)->limit($limit)->get()->map(static function (UpdateNews $news): array {
            $details = $news->details;
            if (is_array($details)) {
                // Kolom histori tetap ada, tetapi detail IDW tidak diekspos.
                unset($details['idw']);
            }

            return [
                'id' => $news->id,
                'cycle_id' => $news->cycle_id,
                'status' => $news->status,
                'is_partial' => $news->is_partial,
                'completed_at' => $news->completed_at?->toIso8601String(),
                'published_at' => $news->published_at?->toIso8601String(),
                'title' => $news->title,
                'summary' => $news->summary,
                'rainfall_changed' => $news->rainfall_changed,
                'wfs_changed' => $news->wfs_changed,
                'details' => $details,
            ];
        });

        return response()->json([
            'data' => $items,
            'total' => $total,
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }
}
