<?php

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
            'activated' => \App\Http\Middleware\EnsureActivated::class,
            'subscribed' => \App\Http\Middleware\EnsureSubscribed::class,
            'mfa' => \App\Http\Middleware\EnsureMfa::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
