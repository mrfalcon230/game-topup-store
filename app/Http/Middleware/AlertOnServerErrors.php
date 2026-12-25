<?php

namespace App\Http\Middleware;

use App\Models\AdminAlert;
use App\Services\AlertService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * A 500 that repeats is a shop that is quietly losing money: the shopper sees an
 * error page and leaves, and nobody finds out until the day's numbers look odd.
 *
 * This counts server errors per five-minute window and raises one alert when the
 * count crosses the line. It never changes the response, and it never throws: an
 * alert path that can break a request is a new outage, not a monitor.
 */
class AlertOnServerErrors
{
    /** Server errors in one window before the seller hears about it. */
    private const THRESHOLD = 5;

    private const WINDOW_SECONDS = 300;

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $response = $next($request);
        } catch (\Throwable $e) {
            // An exception the routing pipeline could not render still leaves
            // the shop broken; count it, then let it go where it was going.
            $this->count($request);

            throw $e;
        }

        if ($response->getStatusCode() >= 500) {
            $this->count($request);
        }

        return $response;
    }

    private function count(Request $request): void
    {
        try {
            $window = (int) floor(time() / self::WINDOW_SECONDS);
            $key = 'alerts:5xx:'.$window;

            Cache::add($key, 0, self::WINDOW_SECONDS * 2);
            $count = (int) Cache::increment($key);

            if ($count === self::THRESHOLD) {
                app(AlertService::class)->raise(
                    AdminAlert::TYPE_SERVER_ERROR_BURST,
                    self::THRESHOLD.' أخطاء سيرفر في '.self::WINDOW_SECONDS.' ثانية',
                    'المسار: '.$request->path().' — راجع storage/logs/laravel.log',
                    ['path' => $request->path(), 'window' => $window],
                );
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
