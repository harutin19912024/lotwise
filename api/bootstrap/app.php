<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // api.lotwise.local/v1/* — versioned JSON API.
            Route::middleware('api')
                ->domain(config('lotwise.domains.api'))
                ->prefix('v1')
                ->group(base_path('routes/api.php'));

            // admin.lotwise.local/* — administration panel.
            Route::middleware('web')
                ->domain(config('lotwise.domains.admin'))
                ->group(base_path('routes/admin.php'));

            // /internal/* — service-to-service (any host; token-protected).
            Route::middleware('api')
                ->prefix('internal')
                ->group(base_path('routes/internal.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Unauthenticated admin requests land on the admin login page.
        $middleware->redirectGuestsTo(fn () => route('admin.login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('v1/*') || $request->is('api/*'),
        );
    })->create();
