<?php

use App\Exceptions\DomainException;
use App\Http\Middleware\CacheStorefrontPage;
use App\Http\Middleware\EnsureApiScope;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\MaintenanceMode;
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

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Behind a tunnel or a load balancer the request arrives over plain
        // HTTP with the visitor's scheme in X-Forwarded-Proto. Without this the
        // page hands the browser http:// asset URLs from an https:// page, the
        // browser blocks them as mixed content, and the site renders unstyled.
        $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_FOR
            | Request::HEADER_X_FORWARDED_HOST
            | Request::HEADER_X_FORWARDED_PORT
            | Request::HEADER_X_FORWARDED_PROTO);

        $middleware->append(SecurityHeaders::class);
        $middleware->web(append: [MaintenanceMode::class]);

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
