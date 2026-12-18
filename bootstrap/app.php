<?php

use App\Http\Middleware\EnsureActivated;
use App\Http\Middleware\EnsureMfa;
use App\Http\Middleware\EnsureOnboarded;
use App\Http\Middleware\EnsureSubscribed;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->validateCsrfTokens(except: ['webhooks/whatsapp', 'webhooks/platform']);
        $middleware->alias([
            'activated' => EnsureActivated::class,
            'onboarded' => EnsureOnboarded::class,
            'subscribed' => EnsureSubscribed::class,
            'mfa' => EnsureMfa::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
