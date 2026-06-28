<?php

use App\Http\Controllers\Admin\ApiSourceController;
use App\Http\Controllers\Admin\Auth\LoginController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ImportController;
use Illuminate\Support\Facades\Route;

// Administration — http://admin.lotwise.local
// (/adminer is proxied to the Adminer container at the Apache layer.)

// Guest auth routes.
Route::middleware('guest:admin')->group(function () {
    Route::get('login', [LoginController::class, 'show'])->name('admin.login');
    Route::post('login', [LoginController::class, 'login'])->name('admin.login.attempt');
});
Route::post('logout', [LoginController::class, 'logout'])->name('admin.logout');

// Authenticated admin panel.
Route::middleware('auth:admin')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('admin.dashboard');
    Route::get('/lots', [DashboardController::class, 'lots'])->name('admin.lots');
    Route::delete('/lots', [DashboardController::class, 'bulkDestroy'])->name('admin.lots.bulk');
    Route::get('/lots/{lot}', [DashboardController::class, 'show'])->name('admin.lots.show');
    Route::delete('/lots/{lot}', [DashboardController::class, 'destroy'])->name('admin.lots.destroy');
    Route::get('/fields', [DashboardController::class, 'fields'])->name('admin.fields');
    Route::get('/import', [ImportController::class, 'form'])->name('admin.import');
    Route::post('/import', [ImportController::class, 'import'])->name('admin.import.run');
    Route::get('/api-source', [ApiSourceController::class, 'form'])->name('admin.api');
    Route::post('/api-source/fetch', [ApiSourceController::class, 'fetch'])->name('admin.api.fetch');
    Route::post('/api-source/sync', [ApiSourceController::class, 'sync'])->name('admin.api.sync');
    Route::get('/settings', [DashboardController::class, 'settings'])->name('admin.settings');
});
