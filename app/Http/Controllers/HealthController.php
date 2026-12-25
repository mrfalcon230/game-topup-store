<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The answer the load balancer asks for. A controller rather than a closure:
 * `route:cache` refuses to serialise a Closure route, and the container boot
 * runs `route:cache`, so a closure here stops the whole deployment.
 */
class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $checks = [
            'database' => $this->database(),
            'cache' => $this->cache(),
        ];

        $healthy = ! in_array(false, $checks, true);

        return response()
            ->json(['ok' => $healthy, 'checks' => $checks], $healthy ? 200 : 503)
            ->header('Cache-Control', 'no-store');
    }

    private function database(): bool
    {
        try {
            DB::select('select 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function cache(): bool
    {
        try {
            Cache::put('health:probe', 'ok', 10);
            $ok = Cache::get('health:probe') === 'ok';
            Cache::forget('health:probe');

            return $ok;
        } catch (Throwable) {
            return false;
        }
    }
}
