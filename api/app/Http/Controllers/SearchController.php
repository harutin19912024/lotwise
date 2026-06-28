<?php

namespace App\Http\Controllers;

use App\Models\Lot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Public JSON API (api.lotwise.local/v1). Laravel owns the data plane and
 * proxies natural-language search to the Python AI service.
 */
class SearchController extends Controller
{
    /** POST /v1/search — proxy a natural-language query to the AI service. */
    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        try {
            $resp = Http::timeout(60)->post(
                rtrim(config('services.ai.url'), '/').'/search',
                ['message' => $validated['message']],
            );
        } catch (\Throwable $e) {
            return response()->json(
                ['error' => 'ai_service_unreachable', 'detail' => $e->getMessage()],
                502,
            );
        }

        return response()->json($resp->json(), $resp->status());
    }

    /** GET /v1/lots — browse the active rolling index. */
    public function lots(Request $request): JsonResponse
    {
        $lots = Lot::query()
            ->active()
            ->orderBy('auction_ends_at')
            ->paginate(min((int) $request->query('per_page', 20), 100));

        return response()->json($lots);
    }

    /** GET /v1/lots/{lot} — a single lot. */
    public function show(Lot $lot): JsonResponse
    {
        return response()->json($lot);
    }
}
