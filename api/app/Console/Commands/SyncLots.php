<?php

namespace App\Console\Commands;

use App\Services\AuctionApiClient;
use App\Services\AuctionSyncService;
use Illuminate\Console\Command;

/**
 * Pulls the auction feed into the DB.
 *   php artisan lots:sync                 # bulk (initial load)
 *   php artisan lots:sync --recent=90     # incremental: lots updated in last 90 min
 *   php artisan lots:sync --prune         # also drop ended lots
 */
class SyncLots extends Command
{
    protected $signature = 'lots:sync
        {--recent= : only lots updated in the last N minutes (incremental)}
        {--max-pages=200 : safety cap on pages pulled}
        {--prune : delete lots whose auction has ended}';

    protected $description = 'Sync auction lots from the source API into the local DB';

    public function handle(AuctionApiClient $client, AuctionSyncService $sync): int
    {
        if (! $client->configured()) {
            $this->error('AUCTIONSAPI_TOKEN is not set — cannot sync.');

            return self::FAILURE;
        }

        $maxPages = (int) $this->option('max-pages');
        $recent = $this->option('recent');
        $progress = fn ($p, $c, $l) => $this->output->write("\r  page {$p} · {$c} cars · {$l} lots");

        if ($recent !== null) {
            $this->info("Incremental sync — lots updated in the last {$recent} min:");
            $res = $sync->syncRecent((int) $recent, $maxPages, $progress);
        } else {
            $this->info('Bulk sync (this may take a while):');
            $res = $sync->syncAll($maxPages, $progress);
        }

        $this->newLine();
        $this->info("Synced {$res['pages']} pages · {$res['cars']} cars · {$res['lots']} lots.");

        if ($this->option('prune')) {
            $n = $sync->prune();
            $this->info("Pruned {$n} ended lots.");
        }

        return self::SUCCESS;
    }
}
