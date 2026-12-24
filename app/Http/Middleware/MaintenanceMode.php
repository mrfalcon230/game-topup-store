<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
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
        if (Setting::get('maintenance_mode', '0') !== '1') {
            return $next($request);
        }

        if ($request->user()?->isAdmin() || $request->is('admin', 'admin/*', 'login', 'logout')) {
            return $next($request);
        }

        return response()->view('errors.maintenance', [
            'message' => Setting::get('maintenance_message', 'بنعمل صيانة سريعة، بنرجع بعد شوية.'),
        ], 503);
    }
}
