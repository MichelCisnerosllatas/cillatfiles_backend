<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Lecturas públicas: 60 por minuto por IP. Los backends que envían el token no tienen
        // límite: todas sus consultas salen de una misma IP.
        RateLimiter::for('public-files', function (Request $request) {
            $apiKey = (string) config('storage.api_key');
            $hasToken = $apiKey !== '' && hash_equals($apiKey, (string) $request->bearerToken());

            return $hasToken ? Limit::none() : Limit::perMinute(60)->by($request->ip());
        });
    }
}
