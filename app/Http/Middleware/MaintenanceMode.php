<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

/**
 * The owner's maintenance switch.
 *
 * When it is on, visitors get one honest page that says the shop is closed for
 * a bit, and the owner keeps working: an admin who is signed in sees the store
 * normally so the switch can be turned back off from the panel.
 */
class MaintenanceMode
{
    public function handle(Request $request, Closure $next): Response
    {
        // Before the first migration there is no settings table at all: a
        // fresh upload has to reach the installer, not a stack trace.
        try {
            $mode = Setting::get('maintenance_mode', '0');
        } catch (\Throwable) {
            return $next($request);
        }

        if ($mode !== '1') {
            return $next($request);
        }

        if ($request->user()?->isAdmin() || $request->is('admin', 'admin/*', 'login', 'logout')) {
            return $next($request);
        }

        // Retry-After is what a crawler and a monitor read. Without it they
        // treat a 503 as a dead page; with it they come back at the right time.
        $eta = config('app.maintenance_eta');
        $seconds = 3600;

        try {
            if (is_string($eta) && trim($eta) !== '') {
                $seconds = (int) max(60, now()->diffInSeconds(Carbon::parse($eta), false));
            }
        } catch (\Throwable) {
            $seconds = 3600;
        }

        return response()
            ->view('errors.maintenance', [
                'message' => Setting::get('maintenance_message', 'بنحدّث حاجة في المتجر. الأوردرات اللي اتدفعت قبل كده زي ما هي، والأكواد بتاعتك محفوظة.'),
            ], 503)
            ->header('Retry-After', (string) $seconds)
            ->header('Cache-Control', 'no-store');
    }
}
