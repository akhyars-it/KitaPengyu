<?php

use App\Http\Middleware\EnsureActiveHouse;
use App\Http\Middleware\EnsureHouseAdmin;
use App\Http\Middleware\EnsureNoActiveHouse;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Railway (and most PaaS) terminate TLS at a proxy in front of the
        // app. Trust its forwarded headers so request IPs (rate limits),
        // HTTPS detection and secure cookies are correct.
        $middleware->trustProxies(
            at: '*',
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO,
        );

        // Global, so every response gets the headers: pages, auth redirects,
        // 404s for unknown URLs and other error pages. Appended after the
        // framework's global middleware, so proxy trust (HTTPS detection for
        // HSTS) has already run.
        $middleware->append(SecurityHeaders::class);

        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'house.active' => EnsureActiveHouse::class,
            'house.none' => EnsureNoActiveHouse::class,
            'house.admin' => EnsureHouseAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
