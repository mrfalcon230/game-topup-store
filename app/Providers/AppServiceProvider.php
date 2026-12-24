<?php

namespace App\Providers;

use App\Models\PaymentGatewaySetting;
use App\Payments\PaymentGatewayManager;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Bound (not singleton) so a gateway configured from the admin panel is
        // picked up by the next resolution, not the next process.
        $this->app->bind(PaymentGatewayManager::class, function ($app): PaymentGatewayManager {
            $saved = [];
            $ready = [];

            try {
                foreach (PaymentGatewaySetting::query()->where('enabled', true)->get() as $setting) {
                    $saved[$setting->key] = $setting->credentials ?? [];

                    if ($setting->isReady()) {
                        $ready[] = $setting->key;
                    }
                }
            } catch (\Throwable) {
                // Before the first migration the store still has to boot, and
                // environment credentials are enough.
            }

            return new PaymentGatewayManager(
                (array) $app['config']->get('payments.gateways', []),
                $saved,
                $ready,
            );
        });
    }

    public function boot(): void
    {
        // Dates are written for Arabic readers everywhere in the app.
        Carbon::setLocale('ar');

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
