<?php

namespace App\Providers;

use App\Services\EnvFile;
use App\Services\StorefrontTheme;
use App\Session\PhpCompatibleFileSessionHandler;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    // Runs before the HTTP middleware stack, so a missing APP_KEY and missing tables are
    // fixed on the first request. This lets the app install itself from the browser:
    // no terminal, Composer or `php artisan` access is required on the host.
    public function register(): void
    {
        $env = $this->app->environmentFilePath();
        if (! is_file($env) && is_file($env.'.example')) {
            @copy($env.'.example', $env);
        }
        if (! config('app.key')) {
            $key = 'base64:'.base64_encode(random_bytes(32));
            try {
                (new EnvFile($env))->set(['APP_KEY' => $key]);
            } catch (\Throwable $e) {
                report($e);
            }
            config(['app.key' => $key, 'app.cipher' => config('app.cipher', 'AES-256-CBC')]);
        }
    }

    public function boot(): void
    {
        $this->app->make('session')->extend('file', function ($app) {
            return new PhpCompatibleFileSessionHandler($app['files'], $app['config']['session.files'], $app['config']['session.lifetime']);
        });
        View::composer('storefront.*', function ($view) {
            $store = $view->getData()['store'] ?? null;
            if (! $store) {
                return;
            }
            $view->with('shopUrl', url('/s/'.($store->slug ?: $store->id)));
            $view->with('sfTheme', StorefrontTheme::palette($store));
        });
        if ($this->app->runningInConsole()) {
            return;
        }
        $marker = $this->app->storagePath('framework/installed');
        if (is_file($marker)) {
            return;
        }
        try {
            if (! Schema::hasTable('users')) {
                Artisan::call('migrate', ['--force' => true]);
                if (! Schema::hasTable('users')) {
                    return;
                }
            }
            @file_put_contents($marker, (string) now());
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
