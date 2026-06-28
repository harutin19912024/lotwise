<?php

use App\Http\Controllers\StorefrontController;
use Illuminate\Support\Facades\Route;

// Storefront — http://lotwise.local
Route::domain(config('lotwise.domains.storefront'))->group(function () {
    Route::get('/', [StorefrontController::class, 'index'])->name('storefront.index');
    Route::post('/search', [StorefrontController::class, 'search'])->name('storefront.search');
    Route::post('/advisor', [StorefrontController::class, 'advisor'])->name('storefront.advisor');
    Route::post('/advise', [StorefrontController::class, 'advise'])->name('storefront.advise');
    Route::get('/lots/{lot}', [StorefrontController::class, 'show'])->name('storefront.show');
});
