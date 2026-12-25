<?php

namespace App\Providers;

use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\ContactController;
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
use PlayerVerify\Contracts\PlayerIdVerifier;
use PlayerVerify\Factory;
use PlayerVerify\Laravel\LaravelCache;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // packages/player-verify is a plain PSR-4 tree. Composer maps it from
        // composer.json; this keeps it loading on a deploy that skipped
        // `composer dump-autoload` (the install script only runs
        // `composer install --no-dev` when composer is present at all).
        spl_autoload_register(function (string $class): void {
            if (! str_starts_with($class, 'PlayerVerify\\')) {
                return;
            }

            $path = base_path('packages/player-verify/src/'.str_replace('\\', '/', substr($class, 13)).'.php');

            if (is_file($path)) {
                require $path;
            }
        });

        // Bound here rather than through the package's own service provider:
        // this app discovers packages from composer's installed.json, and the
        // tree is vendored by hand, so discovery never sees it.
        $this->app->singleton(PlayerIdVerifier::class, function ($app) {
            return Factory::make(
                (array) $app['config']->get('player-verify', []),
                new LaravelCache($app['cache']->store()),
            );
        });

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
        // Read once, from config (never env() directly: config:cache freezes it).
        // TrustProxies falls back to this key when the middleware was registered
        // without a fixed list.
        config(['trustedproxy.proxies' => (string) config('app.trusted_proxies', '')]);

        // Dates are written for Arabic readers everywhere in the app.
        Carbon::setLocale('ar');

        // RULE: a limit keyed on an address alone is a flood guard, so its
        // ceiling has to be high. Small limits belong on an identity — a user,
        // an email, a session — never on the address.
        //
        // Throttles are keyed per visitor, not per address. Egyptian mobile
        // carriers put thousands of people behind one NAT address, so an IP
        // bucket locks a whole network out of the store: the signed-in user or
        // the session is the visitor, and the address keeps a much higher
        // ceiling only as a flood guard.
        RateLimiter::for('api', function (Request $request) {
            // The address is a flood guard, not the identity: one Egyptian
            // mobile network is thousands of people behind one NAT address, and
            // a 60/min bucket keyed on it locks the whole network out before
            // the database is ever under load.
            $limits = [Limit::perMinute(1000)->by('ip:'.$request->ip())];

            if ($user = $request->user()) {
                $limits[] = Limit::perMinute(60)->by('u:'.$user->id);
            } elseif ($request->hasSession()) {
                $limits[] = Limit::perMinute(60)->by('s:'.$request->session()->getId());
            }

            // No session and no user: a machine client (the public catalogue
            // endpoints). It has no identity to key a small bucket on, and the
            // old fallback gave it 60/min *per address* — which is the same
            // shared-NAT lockout, only now for scripts on one host. It gets the
            // address ceiling and nothing smaller.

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
                : app(AuthController::class)->throttledRegister($request)));

        // The contact form is open to strangers, so it is capped per address;
        // the reply is the same message a real sender would see.
        RateLimiter::for('contact', fn (Request $request) => Limit::perHour(5)
            ->by($request->ip())
            ->response(fn (Request $request) => $request->expectsJson()
                ? response()->json(['message' => 'بعتنلنا رسايل كتير من نفس الجهاز. استنى شوية وجرب تاني.'], 429)
                : app(ContactController::class)->throttled($request)));

        // The player-ID check spends a provider call each time. Twenty a minute
        // covers a buyer fixing a typo and stops the endpoint being a free
        // lookup service for someone else's game API.
        RateLimiter::for('player-id', fn (Request $request) => Limit::perMinute(20)
            ->by($request->ip())
            ->response(fn () => response()->json(['state' => 'unknown', 'message' => 'استنى شوية وجرب تاني.'], 429)));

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
        // The per-shopper limit is the real guard. The per-address one is a
        // backstop for a script hammering the form, and it has to stay well
        // above the per-shopper limit: in Egypt a whole mobile carrier's
        // customers can share one NAT address, and forty a minute for a shared
        // address would refuse real buyers while stopping nothing a script
        // could not get around by waiting a minute.
        RateLimiter::for('checkout', fn (Request $request) => [
            Limit::perMinute(12)->by('checkout:user:'.($request->user()?->id ?: $request->ip())),
            Limit::perMinute(120)->by('checkout:ip:'.$request->ip()),
        ]);

        // A shop that boots in production with a published payment secret, or
        // with no trusted proxy, is worse than one that does not boot: the
        // first can be paid with forged webhooks, the second cannot tell one
        // visitor from another for rate limits and logs. Both stop the boot,
        // the same way a missing APP_KEY does.
        if ($this->app->isProduction()) {
            $provider = (string) config('payments.default');

            if ($provider === 'fakegateway') {
                throw new \RuntimeException(
                    'PAYMENT_PROVIDER=fakegateway في الإنتاج. اضبط بوابة حقيقية قبل التشغيل.'
                );
            }

            // The key in .env.example is published, so it encrypts nothing.
            // A shop that kept it would let anyone forge a session cookie.
            if (str_starts_with((string) config('app.key'), 'base64:Sj1/7h3HFDaw2hGbBhtdXUlWjC0y1fY3vmtdz+iTWyk=')) {
                throw new \RuntimeException(
                    'APP_KEY لسه المفتاح التجريبي المنشور. ولّد واحد بـphp artisan key:generate.'
                );
            }

            if (trim((string) config('app.trusted_proxies')) === '') {
                throw new \RuntimeException(
                    'TRUSTED_PROXIES فاضي في الإنتاج. حدد IP الـedge عشان IP العميل ومعدل الطلبات يبقوا صح.'
                );
            }

            // security.txt is the file a stranger writes to when they find a
            // hole in the shop. Published with an address derived from a local
            // APP_URL it says `security@localhost`, which is worse than no file:
            // they give up and post it publicly instead.
            $securityHost = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));

            if (trim((string) config('app.security_contact')) === '' || in_array($securityHost, ['localhost', '127.0.0.1', '0.0.0.0', ''], true) || filter_var($securityHost, FILTER_VALIDATE_IP) !== false) {
                throw new \RuntimeException(
                    'عنوان الأمان في security.txt مش صالح للإنتاج ('.$securityHost.'). اضبط SECURITY_CONTACT أو APP_URL بدومين حقيقي قبل التشغيل.'
                );
            }
        }

        // N+1 queries fail loudly while developing, but never in production.
        Model::preventLazyLoading($this->app->environment('local'));
    }
}
