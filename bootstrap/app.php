<?php

use App\Http\Middleware\EnsureSchoolSelected;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SetCurrentSchool;
use App\Support\Cloudflare;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\RoleMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'school' => EnsureSchoolSelected::class,
            'role' => RoleMiddleware::class,
        ]);

        // Behind Cloudflare: take the visitor's real address and https from
        // Cloudflare's own servers only, so rate limits count each parent
        // separately and links stay on https. Nobody else can fake them.
        $middleware->trustProxies(at: Cloudflare::PROXIES);

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->web(append: [
            HandleAppearance::class,
            SetCurrentSchool::class,
            HandleInertiaRequests::class,
            // No AddLinkHeadersForPreloadedAssets: the page already has the
            // preload tags, and the header (every font and chunk) grew past
            // nginx's 4 KB header buffer and the live site answered 502.
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
