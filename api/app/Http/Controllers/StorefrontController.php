<?php

namespace App\Http\Controllers;

use App\Models\Lot;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Storefront (lotwise.local) — the public car browser: a filterable grid plus
 * the natural-language AI search box that is the product's whole point.
 */
class StorefrontController extends Controller
{
    private const TOTAL_EXPR = 'current_bid + estimated_fees + COALESCE(estimated_repair, 0)';

    /** GET / — filterable listing of active lots. */
    public function index(Request $request): View
    {
        $query = Lot::query()->active();

        if ($request->filled('make')) {
            $query->where('make', $request->string('make'));
        }
        if ($request->filled('body_type')) {
            $query->where('body_type', $request->string('body_type'));
        }
        if ($request->filled('state')) {
            $query->where('location_state', $request->string('state'));
        }
        if ($request->filled('max_total')) {
            $query->whereRaw(self::TOTAL_EXPR.' <= ?', [(int) $request->integer('max_total')]);
        }
        if ($request->filled('max_damage')) {
            $ranks = ['none' => 0, 'minor' => 1, 'moderate' => 2, 'severe' => 3];
            $ceil = $ranks[$request->string('max_damage')->toString()] ?? 3;
            $query->whereIn('damage_severity', array_keys(array_filter($ranks, fn ($r) => $r <= $ceil)));
        }

        // Whitelisted sort options (label => order applier), default = cheapest.
        $sort = $request->string('sort')->toString();
        match ($sort) {
            'price_desc' => $query->orderByRaw(self::TOTAL_EXPR.' DESC'),
            'sale_date' => $query->orderByRaw('sale_date ASC NULLS LAST'),
            'sale_date_desc' => $query->orderByRaw('sale_date DESC NULLS LAST'),
            'year_desc' => $query->orderByRaw('year DESC NULLS LAST'),
            'miles_asc' => $query->orderByRaw('odometer ASC NULLS LAST'),
            default => $query->orderByRaw(self::TOTAL_EXPR.' ASC'),
        };

        $lots = $query
            ->paginate(24)
            ->withQueryString();

        return view('storefront.index', [
            'lots' => $lots,
            'sort' => in_array($sort, ['price_desc', 'sale_date', 'sale_date_desc', 'year_desc', 'miles_asc'], true) ? $sort : 'price_asc',
            'filters' => $request->only(['make', 'body_type', 'state', 'max_total', 'max_damage']),
            'makes' => Lot::active()->distinct()->orderBy('make')->pluck('make'),
            'bodyTypes' => Lot::active()->distinct()->orderBy('body_type')->pluck('body_type'),
            'states' => Lot::active()->whereNotNull('location_state')->distinct()->orderBy('location_state')->pluck('location_state'),
        ]);
    }

    /** POST /search — run the natural-language AI pipeline and render results. */
    public function search(Request $request): View
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $result = null;
        $error = null;
        try {
            $resp = Http::timeout(60)->post(
                rtrim(config('services.ai.url'), '/').'/search',
                ['message' => $validated['message']],
            );
            $result = $resp->json();
        } catch (\Throwable $e) {
            $error = 'The AI search service is unavailable right now. Please try again.';
        }

        return view('storefront.results', [
            'message' => $validated['message'],
            'result' => $result,
            'error' => $error,
        ]);
    }

    /** POST /advisor — conversational AI search (JSON, for the widget). */
    public function advisor(Request $request): JsonResponse
    {
        $data = $request->validate([
            'conversation' => ['required', 'array', 'min:1', 'max:30'],
            'conversation.*' => ['required', 'string', 'max:1000'],
            'direct' => ['nullable', 'boolean'],
        ]);

        try {
            $resp = Http::timeout(90)->post(
                rtrim(config('services.ai.url'), '/').'/search',
                [
                    'conversation' => array_values($data['conversation']),
                    'direct' => $request->boolean('direct'),
                ],
            );
        } catch (\Throwable $e) {
            return response()->json(['error' => 'ai_service_unreachable'], 502);
        }

        return response()->json($resp->json(), $resp->status());
    }

    /** POST /advise — explain/recommend an answer to a clarifying question. */
    public function advise(Request $request): JsonResponse
    {
        $data = $request->validate([
            'conversation' => ['present', 'array', 'max:30'],
            'conversation.*' => ['string', 'max:1000'],
            'question' => ['nullable', 'string', 'max:300'],
            'topic' => ['nullable', 'string', 'max:60'],
            'lots' => ['nullable', 'array', 'max:12'],
        ]);

        try {
            $resp = Http::timeout(60)->post(
                rtrim(config('services.ai.url'), '/').'/advise',
                [
                    'conversation' => array_values($data['conversation'] ?? []),
                    'question' => $data['question'] ?? null,
                    'topic' => $data['topic'] ?? null,
                    'lots' => array_values($data['lots'] ?? []),
                ],
            );
        } catch (\Throwable $e) {
            return response()->json(['error' => 'ai_service_unreachable'], 502);
        }

        return response()->json($resp->json(), $resp->status());
    }

    /** GET /lots/{lot} — public detail page. */
    public function show(Lot $lot): View
    {
        return view('storefront.show', ['lot' => $lot]);
    }
}
