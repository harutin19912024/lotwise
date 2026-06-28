<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Thin client for the auction data API (auctionsapi.com).
 *
 * NOTE: this provider is a third-party reseller, NOT an authorized Copart/IAAI
 * partner — used for DEV/EVAL only (see Documentation/02-data-sourcing.md). The
 * client is intentionally generic so it can be repointed at an authorized feed.
 */
class AuctionApiClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly ?string $key,
    ) {}

    public function configured(): bool
    {
        return ! empty($this->key);
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(rtrim($this->baseUrl, '/'))
            ->withHeaders(['x-api-key' => $this->key])
            ->acceptJson()
            ->connectTimeout(8)
            ->timeout(14);
    }

    /** Fetch one lot by number (optionally scoped to copart_com / iaai_com). */
    public function searchLot(string $lot, ?string $domain = null): ?array
    {
        $path = '/search-lot/'.rawurlencode($lot).($domain ? '/'.$domain : '');

        return $this->http()->get($path)->json('data');
    }

    /** Fetch by VIN. */
    public function searchVin(string $vin): ?array
    {
        return $this->http()->get('/search-vin/'.rawurlencode($vin))->json('data');
    }

    /** One page of active cars. Returns the decoded body (data/links/meta). */
    public function cars(int $page = 1, int $perPage = 50): array
    {
        return $this->http()->get('/cars', ['page' => $page, 'per_page' => $perPage])->json() ?? [];
    }

    /** Raw /cars page with arbitrary filters (page/per_page/minutes/...). */
    public function fetch(array $filters): array
    {
        return $this->http()->get('/cars', $filters)->json() ?? [];
    }

    /** Filtered active-cars query (manufacturer_id, body_type, year, price_to, …). */
    public function searchCars(array $filters): array
    {
        return $this->http()->get('/cars', $filters)->json('data') ?? [];
    }

    /** Resolve a make name to its manufacturer_id (cached 24h). */
    public function manufacturerId(string $name): ?int
    {
        $map = Cache::remember('auctionsapi:makemap', now()->addDay(), function () {
            // Correct endpoint is /manufacturers/cars (returns all ~424 makes).
            $rows = $this->http()->get('/manufacturers/cars', ['per_page' => 1000])->json('data') ?? [];
            $out = [];
            foreach ($rows as $m) {
                if (isset($m['name'], $m['id'])) {
                    $out[Str::lower($m['name'])] = (int) $m['id'];
                }
            }
            return $out;
        });

        return $map[Str::lower(trim($name))] ?? null;
    }

    /** Resolve a model name to its model_id within a manufacturer (cached 24h). */
    public function modelId(int $manufacturerId, string $name): ?int
    {
        $map = Cache::remember("auctionsapi:models:{$manufacturerId}", now()->addDay(), function () use ($manufacturerId) {
            $rows = $this->http()->get("/models/{$manufacturerId}/cars", ['per_page' => 1000])->json('data') ?? [];
            $out = [];
            foreach ($rows as $m) {
                if (isset($m['name'], $m['id'])) {
                    // Normalize so "C-HR" matches "CH-R"/"chr", "RAV 4" matches "RAV4".
                    $out[$this->normModel($m['name'])] = (int) $m['id'];
                }
            }
            return $out;
        });

        return $map[$this->normModel($name)] ?? null;
    }

    private function normModel(string $s): string
    {
        return preg_replace('/[^a-z0-9]/', '', Str::lower($s));
    }
}
