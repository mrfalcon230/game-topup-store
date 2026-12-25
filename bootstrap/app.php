<?php

use App\Exceptions\DomainException;
use App\Http\Middleware\AlertOnServerErrors;
use App\Http\Middleware\CacheStorefrontPage;
use App\Http\Middleware\CaptureAuditContext;
use App\Http\Middleware\EnsureApiScope;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\InstallerGate;
use App\Http\Middleware\MaintenanceMode;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\TrackVisit;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

// `expose_php = Off` in docker/php.ini does this for the container, but a host
// that runs its own php.ini would still announce the PHP version in every
// response. Removing the header here costs nothing and does not depend on a
// file the deploy may not install.
if (! headers_sent()) {
    header_remove('X-Powered-By');
}

// A fresh copy has no .env, and Laravel's own default environment is
// production: the app would refuse to boot (demo payment gateway, no APP_KEY)
// before the installer could offer a single page. The installer owns the first
// .env: it is a copy of .env.example, and step three fills in the real values.
if (! is_file(__DIR__.'/../.env')
    && is_file(__DIR__.'/../.env.example')
    && ! is_file(__DIR__.'/../storage/app/installed.lock')) {
    @copy(__DIR__.'/../.env.example', __DIR__.'/../.env');
    @chmod(__DIR__.'/../.env', 0600);
}

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // The installer lives outside the web group so its first screen can
            // answer before an APP_KEY exists. See routes/install.php.
            Route::middleware(InstallerGate::class)->group(base_path('routes/install.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Proxies are trusted from config('trustedproxy.proxies'), set in
        // AppServiceProvider from TRUSTED_PROXIES. Trusting '*' here let any
        // visitor forge X-Forwarded-For (rate limits and logs lie) and
        // X-Forwarded-Host (password-reset links point at their own host).

        $middleware->append(SecurityHeaders::class);

        // Both of these belong inside the routing pipeline, not the global
        // stack: an exception thrown in a route is rendered to a 500 response
        // by the routing pipeline, so a global middleware never sees it.
        $middleware->web(append: [
            SetLocale::class,
            MaintenanceMode::class,
            CaptureAuditContext::class,
            AlertOnServerErrors::class,
        ]);

        $middleware->api(append: [
            AlertOnServerErrors::class,
        ]);

        $middleware->alias([
            'admin' => EnsureUserIsAdmin::class,
            'catalog.cache' => CacheStorefrontPage::class,
            'track.visit' => TrackVisit::class,
            'scope' => EnsureApiScope::class,
        ]);

        $middleware->api(prepend: [
            ForceJsonResponse::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A screen of the installer must never come back as a white page or a
        // stack trace. Whatever breaks, the person gets one sentence and the
        // path of the log with the details.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('install', 'install/*')) {
                return null;
            }

            if ($e instanceof ValidationException
                || $e instanceof HttpResponseException) {
                return null;
            }

            if ($e instanceof HttpExceptionInterface
                && $e->getStatusCode() < 500) {
                return null;
            }

            report($e);

            $message = config('app.debug')
                ? get_class($e).': '.$e->getMessage()
                : 'حصلت مشكلة مش متوقعة أثناء التثبيت. التفاصيل الكاملة في storage/logs/laravel.log.';

            try {
                return response()->view('install.error', ['message' => $message], 500);
            } catch (Throwable) {
                return response(
                    '<!doctype html><html lang="ar" dir="rtl"><meta charset="utf-8">'
                    .'<body style="font-family:Tahoma;padding:32px"><h1>التثبيت وقف</h1><p>'
                    .e($message).'</p><p>التفاصيل في storage/logs/laravel.log</p></body></html>',
                    500
                );
            }
        });

        // Every API error comes back in one shape: {message, errors?}.
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());

        $exceptions->render(function (ValidationException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'message' => 'البيانات المرسلة فيها أخطاء.',
                'errors' => $e->errors(),
            ], 422);
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json(['message' => 'محتاج تسجل الدخول الأول.'], 401);
        });

        $exceptions->render(function (ModelNotFoundException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json(['message' => 'الحاجة المطلوبة مش موجودة.'], 404);
        });

        // The framework's throttle reply is English; every message a caller
        // sees comes back in the store's language.
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            $seconds = max(1, (int) ($e->getHeaders()['Retry-After'] ?? 60));

            // Keep a message that already explains itself (the login screen
            // says which counter tripped); only replace the framework's English
            // default.
            $message = $e->getMessage() === 'Too Many Attempts.'
                ? 'حاولت كتير، استنى '.$seconds.' ثانية وجرب تاني.'
                : $e->getMessage();

            if ($request->is('api/*')) {
                return response()->json(['message' => $message], 429, ['Retry-After' => $seconds]);
            }

            return response($message, 429, ['Retry-After' => $seconds]);
        });

        $exceptions->render(function (DomainException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'message' => $e->getMessage(),
                'code' => $e->errorCode(),
            ], $e->statusCode());
        });
    })->create();
