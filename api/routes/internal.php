<?php

use App\Http\Controllers\Internal\SourceController;
use Illuminate\Support\Facades\Route;

// Service-to-service endpoints (no public domain). Token-protected; called by
// the AI service for on-demand data top-up. Mounted under /internal.
Route::post('/source/top-up', [SourceController::class, 'topUp'])->name('internal.source.topup');
