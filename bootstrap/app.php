<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::middleware('api')
                ->prefix('api/admin')
                ->group(base_path('routes/admin.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'BusinessOwner' => \App\Http\Middleware\BusinessOwner::class,
            'businessManager' => \App\Http\Middleware\businessManager::class,
            'subscribed' => \App\Http\Middleware\ActiveSubscription::class,
            'business.active' => \App\Http\Middleware\EnsureBusinessActive::class,
            'admin.role' => \App\Http\Middleware\EnsureAdminRole::class,
            'admin.write' => \App\Http\Middleware\EnsureAdminCanWrite::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->shouldRenderJsonWhen(function ($request, \Throwable $e) {
            return $request->is('api/*') || $request->expectsJson();
        });
    })->create();
