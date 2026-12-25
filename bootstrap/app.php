<?php

use App\Exceptions\DomainException;
use App\Http\Middleware\CacheStorefrontPage;
use App\Http\Middleware\EnsureApiScope;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\MaintenanceMode;
use App\Http\Middleware\AlertOnServerErrors;
use App\Http\Middleware\CaptureAuditContext;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\TrackVisit;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

// `expose_php = Off` in docker/php.ini does this for the container, but a host
// that runs its own php.ini would still announce the PHP version in every
// response. Removing the header here costs nothing and does not depend on a
// file the deploy may not install.
if (! headers_sent()) {
    header_remove('X-Powered-By');
}

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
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
            \App\Http\Middleware\SetLocale::class,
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
