<?php

namespace App\Providers;

use App\Payments\PaymentGatewayManager;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PaymentGatewayManager::class, fn ($app) => new PaymentGatewayManager(
            (array) $app['config']->get('payments.gateways', []),
        ));
    }

    public function boot(): void
    {
        // Throttles are keyed per token (or per IP before authentication) so
        // one noisy client cannot exhaust the allowance of another.
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)
            ->by($request->user()?->id ?: $request->ip()));

        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(5)
            ->by($request->ip()));

        RateLimiter::for('webhooks', fn (Request $request) => Limit::perMinute(120)
            ->by($request->ip()));

        // N+1 queries fail loudly while developing, but never in production.
        Model::preventLazyLoading($this->app->environment('local'));
    }
}
