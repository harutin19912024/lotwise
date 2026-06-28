<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuctionApiClient;
use App\Services\AuctionApiMapper;
use App\Services\AuctionSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admin tools for the auction data API (auctionsapi.com). DEV/EVAL only —
 * a third-party reseller, not an authorized feed (see D-016). The client is
 * provider-agnostic so this swaps onto an authorized feed later.
 */
class ApiSourceController extends Controller
{
    public function form(AuctionApiClient $client): View
    {
        return view('admin.api-source', [
            'configured' => $client->configured(),
            'result' => session('api_result'),
        ]);
    }

    /** POST /api-source/fetch — pull one lot (by number) or VIN and upsert it. */
    public function fetch(Request $request, AuctionApiClient $client, AuctionApiMapper $mapper): RedirectResponse
    {
        $data = $request->validate([
            'mode' => ['required', 'in:lot,vin'],
            'value' => ['required', 'string', 'max:64'],
            'domain' => ['nullable', 'in:copart_com,iaai_com'],
        ]);

        try {
            $car = $data['mode'] === 'vin'
                ? $client->searchVin($data['value'])
                : $client->searchLot($data['value'], $data['domain'] ?? null);
        } catch (\Throwable $e) {
            return back()->with('api_result', ['error' => 'API request failed: '.$e->getMessage()]);
        }

        if (! $car) {
            return back()->with('api_result', ['error' => 'No vehicle found for that '.$data['mode'].'.']);
        }

        $n = $mapper->upsertCar($car, 'auctionsapi');

        return back()->with('api_result', [
            'ok' => "Imported {$n} lot(s) for ".($car['title'] ?? $data['value']).'.',
            'title' => $car['title'] ?? null,
        ]);
    }

    /** POST /api-source/sync — pull N pages of the feed and upsert them. */
    public function sync(Request $request, AuctionSyncService $sync): RedirectResponse
    {
        $pages = max(1, min((int) $request->integer('pages', 5), 40));

        try {
            $recent = $request->filled('recent') ? (int) $request->integer('recent') : null;
            $res = $recent
                ? $sync->syncRecent($recent, $pages)
                : $sync->syncAll($pages);
        } catch (\Throwable $e) {
            return back()->with('api_result', ['error' => 'Sync failed: '.$e->getMessage()]);
        }

        return back()->with('api_result', [
            'ok' => "Synced {$res['pages']} pages · {$res['cars']} cars · {$res['lots']} lots.",
        ]);
    }
}
