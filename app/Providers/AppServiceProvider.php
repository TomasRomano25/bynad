<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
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
        Vite::prefetch(concurrency: 3);

        // The remote MCP endpoint is reachable from the internet: cap how fast
        // anyone can hammer it, by token so a leaked one can be spotted.
        RateLimiter::for('mcp', fn (Request $request) => Limit::perMinute(120)
            ->by(sha1((string) ($request->bearerToken() ?: $request->ip()))));
    }
}
