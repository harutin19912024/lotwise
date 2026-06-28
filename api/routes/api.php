<?php

use App\Http\Controllers\SearchController;
use Illuminate\Support\Facades\Route;

// Mounted at http://api.lotwise.local/v1/ (domain + prefix in bootstrap/app.php).

Route::get('/health', fn () => ['status' => 'ok', 'version' => 'v1']);

// Natural-language search -> proxied to the AI service.
Route::post('/search', [SearchController::class, 'search']);

// Browse the active rolling index of lots.
Route::get('/lots', [SearchController::class, 'lots']);
Route::get('/lots/{lot}', [SearchController::class, 'show']);
