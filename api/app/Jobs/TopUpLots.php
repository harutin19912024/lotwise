<?php

namespace App\Jobs;

use App\Services\AuctionApiClient;
use App\Services\AuctionApiMapper;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Background top-up: fetch lots for a search's criteria and store them, OUTSIDE
 * the user's request path. Searches return instantly from the local DB; this job
 * fills gaps for next time. Throttled at dispatch (SourceController) so we don't
 * queue duplicates; respects the API rate limit (a 429 yields no data → no-op).
 */
class TopUpLots implements ShouldQueue
{
    use Queueable;

    /** @param array $criteria make, body_type, budget_total, year_min, year_max */
    public function __construct(public array $criteria) {}

    /** Our body-type names → the API's numeric body_type IDs. */
    private const BODY_IDS = [
        'sedan' => 1, 'wagon' => 2, 'coupe' => 3, 'pickup' => 4, 'truck' => 4,
        'suv' => 5, 'crossover' => 5, 'minivan' => 7, 'van' => 7, 'hatchback' => 11,
    ];

    /** drive descriptors → the API's drive_wheel IDs (rear=1, front=2, all=3). */
    private const DRIVE_IDS = [
        '4x4' => 3, '4wd' => 3, 'awd' => 3, 'all' => 3,
        'fwd' => 2, 'front' => 2, 'rwd' => 1, 'rear' => 1,
    ];

    public function handle(AuctionApiClient $client, AuctionApiMapper $mapper): void
    {
        if (! $client->configured()) {
            return;
        }

        $c = $this->criteria;
        // exclude_expired_auctions=1 → active inventory only (not historical).
        $filters = ['per_page' => 50, 'exclude_expired_auctions' => 1];

        $mid = ! empty($c['make']) ? $client->manufacturerId($c['make']) : null;
        if ($mid) {
            $filters['manufacturer_id'] = $mid;
            // Prefer a precise model_id; fall back to title search via `name`.
            if (! empty($c['model'])) {
                if ($modelId = $client->modelId($mid, $c['model'])) {
                    $filters['model_id'] = $modelId;
                } else {
                    $filters['name'] = $c['model'];
                }
            }
        } elseif (! empty($c['model'])) {
            $filters['name'] = $c['model'];           // title search without a make
        }

        if (! empty($c['body_type']) && isset(self::BODY_IDS[strtolower($c['body_type'])])) {
            $filters['body_type'] = self::BODY_IDS[strtolower($c['body_type'])];
        }
        if (! empty($c['drive']) && isset(self::DRIVE_IDS[strtolower($c['drive'])])) {
            $filters['drive_wheel'] = self::DRIVE_IDS[strtolower($c['drive'])];
        }
        if (! empty($c['year_min'])) {
            $filters['from_year'] = $c['year_min'];
        }
        if (! empty($c['year_max'])) {
            $filters['to_year'] = $c['year_max'];
        }
        // Budget: rough cap on current bid (all-in is filtered precisely locally).
        if (! empty($c['budget_total'])) {
            $filters['bid_price_to'] = $c['budget_total'];
        }

        // Need at least one real targeting filter beyond per_page/exclude flag.
        if (count($filters) <= 2) {
            return;
        }

        try {
            $cars = $client->searchCars($filters);    // [] on a 429 → no-op
        } catch (\Throwable) {
            return;
        }

        foreach ($cars as $car) {
            $mapper->upsertCar($car, 'auctionsapi');
        }
    }
}
