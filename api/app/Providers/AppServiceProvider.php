<?php

namespace App\Providers;

use App\Services\AuctionApiClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(AuctionApiClient::class, fn () => new AuctionApiClient(
            (string) config('services.auctionsapi.url'),
            config('services.auctionsapi.key'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
