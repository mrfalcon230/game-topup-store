<?php

namespace App\Http\Middleware;

use App\Models\Visit;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Counts one visit per browser session per day and remembers where it came
 * from, which is what the conversion report divides orders by.
 */
class TrackVisit
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->isMethod('GET') || $response->getStatusCode() !== 200) {
            return $response;
        }

        try {
            // One visit per session per day, decided atomically in the cache so
            // two parallel requests cannot both count.
            $seen = Cache::add(
                'visit:'.$request->session()->getId().':'.now()->toDateString(),
                true,
                now()->endOfDay(),
            );

            if (! $seen) {
                return $response;
            }

            Visit::query()->firstOrCreate(
                [
                    'session_id' => $request->session()->getId(),
                    'created_at' => now()->startOfDay(),
                ],
                [
                    'source' => $this->source($request),
                    'referrer' => mb_substr((string) $request->headers->get('referer'), 0, 250),
                    'landing_path' => mb_substr($request->path(), 0, 250),
                    'ip' => $request->ip(),
                ],
            );
        } catch (Throwable $e) {
            // Analytics must never break a page.
            report($e);
        }

        return $response;
    }

    private function source(Request $request): string
    {
        $utm = $request->query('utm_source');

        if (is_string($utm) && $utm !== '') {
            return mb_substr(strtolower($utm), 0, 40);
        }

        $referrer = (string) $request->headers->get('referer');

        if ($referrer === '') {
            return 'direct';
        }

        $host = parse_url($referrer, PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return 'direct';
        }

        if (str_contains($host, (string) parse_url((string) config('app.url'), PHP_URL_HOST))) {
            return 'internal';
        }

        return mb_substr(strtolower(preg_replace('/^www\./', '', $host) ?? $host), 0, 40);
    }
}
