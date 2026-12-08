<?php

declare(strict_types=1);

use App\Shared\Http\ApiExceptionRenderer;
use App\Shared\Http\Middleware\AssignRequestId;
use App\Shared\Http\Middleware\EnsureIdempotency;
use App\Shared\Http\Middleware\ForceJsonResponse;
use App\Shared\Http\Middleware\SetLocaleFromRequest;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Global, so they also run for unmatched routes (404) and every error carries
        // a request ID, the right language and a JSON body. Each one only acts on api/*
        // where that matters.
        $middleware->prepend([
            AssignRequestId::class,
            ForceJsonResponse::class,
            SetLocaleFromRequest::class,
        ]);

        // ADR-005: Route::post(...)->middleware('idempotent:sos')
        $middleware->alias([
            'idempotent' => EnsureIdempotency::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // ADR-005 error envelope for every API error.
        $exceptions->render(
            fn (Throwable $e, Request $request) => $request->is('api/*')
                ? app(ApiExceptionRenderer::class)->render($e)
                : null,
        );
    })->create();
