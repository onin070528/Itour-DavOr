<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Application bootstrap — routing, middleware and exception configuration.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Http\Middleware\EnsureLguHasMunicipality;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\ForcePasswordChange;
use App\Support\SecurityLogger;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => EnsureUserHasRole::class,
            'lgu.municipality' => EnsureLguHasMunicipality::class,
        ]);

        // Every web route, so no URL bypasses the first-login password change.
        $middleware->web(append: [ForcePasswordChange::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // A request that ends in 403 is a genuine refusal: recorded once
        // here (never throws), then rendered as usual (returns null).
        $exceptions->render(function (HttpExceptionInterface $objException, Request $objRequest) {
            if ($objException->getStatusCode() === 403) {
                SecurityLogger::forbiddenResponse($objRequest);
            }

            return null;
        });
    })->create();
