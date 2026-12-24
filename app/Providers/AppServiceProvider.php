<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\PaymentGatewaySetting;
use App\Models\Product;
use App\Payments\PaymentGatewayManager;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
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

        // Throttles are keyed per visitor, not per address. Egyptian mobile
        // carriers put thousands of people behind one NAT address, so an IP
        // bucket locks a whole network out of the store: the signed-in user or
        // the session is the visitor, and the address keeps a much higher
        // ceiling only as a flood guard.
        RateLimiter::for('api', function (Request $request) {
            $visitor = $request->user()?->id
                ? 'u:'.$request->user()->id
                : ($request->hasSession() ? 's:'.$request->session()->getId() : null);

            $limits = [Limit::perMinute(600)->by('ip:'.$request->ip())];

            if ($visitor !== null) {
                $limits[] = Limit::perMinute(60)->by($visitor);
            } else {
                $limits[] = Limit::perMinute(60)->by('ip:'.$request->ip());
            }

            return $limits;
        });

        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(5)
            ->by($request->ip()));

        // Signing up is the cheapest way to fill the users table with junk:
        // five an hour from one address is plenty for a real person.
        RateLimiter::for('register', fn (Request $request) => Limit::perHour(5)
            ->by($request->ip())
            ->response(fn (Request $request) => $request->expectsJson()
                ? response()->json(['message' => 'حاولت تسجل حسابات كتير من نفس الجهاز. استنى ساعة وجرب تاني.'], 429)
                : back()->withErrors(['email' => 'حاولت تسجل حسابات كتير من نفس الجهاز. استنى ساعة وجرب تاني.'])->withInput()));

        // The contact form is open to strangers, so it is capped per address;
        // the reply is the same message a real sender would see.
        RateLimiter::for('contact', fn (Request $request) => Limit::perHour(5)
            ->by($request->ip())
            ->response(fn (Request $request) => redirect()
                ->route('pages.contact')
                ->withInput()
                ->withErrors(['message' => 'بعتنلنا رسايل كتير من نفس الجهاز. استنى شوية وجرب تاني.'])));

        RateLimiter::for('webhooks', fn (Request $request) => Limit::perMinute(120)
            ->by($request->ip()));

        // The storefront layout carries the platform strip and the footer links
        // on every page, not just the home page, so the list is shared with the
        // layout itself. Before the first migration there is no catalogue yet,
        // and the store still has to boot.
        View::composer('layouts.store', function ($view): void {
            try {
                $platforms = Product::query()->active()->distinct()->orderBy('platform')->pluck('platform');
                // The menu the visitor sees comes from the category tree, so a
                // category added or hidden in the admin panel shows up (or
                // disappears) here without a deploy.
                $menu = Category::navigation();
            } catch (\Throwable) {
                $platforms = collect();
                $menu = collect();
            }

            $view->with('platforms', $platforms)->with('menu', $menu);
        });

        // Checkout is the one page that reserves stock and touches money, so a
        // signed-in shopper gets a working allowance rather than an open door.
        RateLimiter::for('checkout', fn (Request $request) => [
            Limit::perMinute(12)->by('checkout:user:'.($request->user()?->id ?: $request->ip())),
            Limit::perMinute(40)->by('checkout:ip:'.$request->ip()),
        ]);

        // N+1 queries fail loudly while developing, but never in production.
        Model::preventLazyLoading($this->app->environment('local'));
    }
}
