<?php

namespace App\Providers;

use App\Auth\ApiKeyGuard;
use App\Support\ApiKeyContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class ApiKeyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One key per request: the guard fills it, the scope middleware and the
        // limiter read it back. `scoped`, not `singleton`: a long-lived worker
        // (Octane, a queue daemon) would otherwise keep answering with the key
        // of whichever request happened to come first.
        $this->app->scoped(ApiKeyContext::class);
    }

    public function boot(): void
    {
        Auth::extend('api-key', function ($app, string $name, array $config): ApiKeyGuard {
            return new ApiKeyGuard(
                $app['request'],
                Auth::createUserProvider($config['provider']),
                $app->make(ApiKeyContext::class),
            );
        });

        // Each key carries its own ceiling, so a big reseller and a small one do
        // not share one bucket. The auth middleware runs first and resolves the
        // key into the context, so by the time the limiter asks, it is known.
        RateLimiter::for('api.key', function (Request $request) {
            $key = app(ApiKeyContext::class)->key();

            return Limit::perMinute($key?->rate_limit_per_minute ?? 60)
                ->by($key?->id ?? $request->ip())
                ->response(fn () => response()->json([
                    'message' => 'تعديت الحد المسموح من الطلبات.',
                    'code' => 'rate_limited',
                ], 429));
        });
    }
}
