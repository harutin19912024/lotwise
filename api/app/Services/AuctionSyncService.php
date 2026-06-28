<?php

namespace App\Services;

use App\Models\Lot;

/**
 * Pulls the auction feed into our DB (the rolling local mirror). Paginates
 * /cars, upserts via {@see AuctionApiMapper}, and throttles to the provider's
 * limit (≈2 req/sec). Bulk for the initial load, `minutes=` for incremental.
 *
 * Source is auctionsapi.com (paid + provider-sanctioned bulk collection), still
 * a reseller — see D-003/D-016. Swappable onto an authorized feed.
 */
class AuctionSyncService
{
    /** Throttle between page requests (ms). 500ms ≈ 2 req/sec (their cap is 2-3). */
    public int $sleepMs = 500;

    public function __construct(
        private readonly AuctionApiClient $client,
        private readonly AuctionApiMapper $mapper,
    ) {}

    /**
     * Page through /cars (optionally filtered) and upsert everything.
     *
     * @param  callable|null  $onPage  fn(int $page, int $cars, int $lots): void
     * @return array{pages:int,cars:int,lots:int}
     */
    public function pull(array $filters = [], int $maxPages = 200, int $perPage = 50, ?callable $onPage = null): array
    {
        $pages = $cars = $lots = 0;

        for ($p = 1; $p <= $maxPages; $p++) {
            $body = $this->client->fetch(array_merge($filters, ['page' => $p, 'per_page' => $perPage]));
            $data = $body['data'] ?? [];
            if (empty($data)) {
                break;
            }

            foreach ($data as $car) {
                $lots += $this->mapper->upsertCar($car, 'auctionsapi');
                $cars++;
            }
            $pages++;
            if ($onPage) {
                $onPage($p, $cars, $lots);
            }

            if (empty($body['links']['next'] ?? null)) {
                break;                       // last page
            }
            usleep($this->sleepMs * 1000);   // rate limit
        }

        return ['pages' => $pages, 'cars' => $cars, 'lots' => $lots];
    }

    /** Active inventory (initial load) — exclude expired/ended auctions. */
    public function syncAll(int $maxPages = 200, ?callable $onPage = null): array
    {
        return $this->pull(['exclude_expired_auctions' => 1], $maxPages, onPage: $onPage);
    }

    /** Only lots updated in the last N minutes (incremental). */
    public function syncRecent(int $minutes, int $maxPages = 200, ?callable $onPage = null): array
    {
        return $this->pull(['minutes' => $minutes], $maxPages, onPage: $onPage);
    }

    /** Drop lots whose auction ended more than $graceDays ago (opt-in). */
    public function prune(int $graceDays = 0): int
    {
        return Lot::query()
            ->where('source', 'auctionsapi')
            ->whereNotNull('auction_ends_at')
            ->where('auction_ends_at', '<', now()->subDays($graceDays))
            ->delete();
    }
}
