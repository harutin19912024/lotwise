<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Jobs\TopUpLots;
use App\Services\AuctionApiClient;
use App\Services\AuctionApiMapper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Internal (service-to-service) data-plane endpoint. The AI service calls this on
 * a DB miss to top up candidates from the auction API on demand (cache-through),
 * so we don't mirror the whole catalogue. Protected by a shared internal token.
 *
 * DEV/EVAL: source is auctionsapi.com (not authorized — see D-016). Swappable
 * onto an authorized feed.
 */
class SourceController extends Controller
{
    public function topUp(
        Request $request,
        AuctionApiClient $client,
        AuctionApiMapper $mapper,
    ): JsonResponse {
        // Shared-secret auth (set INTERNAL_API_TOKEN in env).
        $expected = (string) config('services.internal.token');
        if ($expected === '' || ! hash_equals($expected, (string) $request->header('X-Internal-Token'))) {
            return response()->json(['error' => 'unauthorized'], 401);
        }
        if (! $client->configured()) {
            return response()->json(['skipped' => 'api_not_configured'], 200);
        }

        $criteria = $request->validate([
            'make' => ['nullable', 'string', 'max:50'],
            'model' => ['nullable', 'string', 'max:50'],
            'body_type' => ['nullable', 'string', 'max:30'],
            'drive' => ['nullable', 'string', 'max:20'],
            'budget_total' => ['nullable', 'integer', 'min:1'],
            'year_min' => ['nullable', 'integer'],
            'year_max' => ['nullable', 'integer'],
        ]);

        // Throttle: don't queue the same top-up more than once per 30 min.
        $cacheKey = 'topup:'.md5(json_encode($criteria));
        if (Cache::has($cacheKey)) {
            return response()->json(['skipped' => 'recent']);
        }
        Cache::put($cacheKey, true, now()->addMinutes(30));

        // Fire-and-forget: fetch + store happen in the queue worker, OFF the
        // user's request path (so search stays instant and the API isn't hit
        // synchronously). Fills the DB for next time.
        TopUpLots::dispatch($criteria);

        return response()->json(['queued' => true], 202);
    }
}
