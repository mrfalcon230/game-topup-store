<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Which language this request speaks.
 *
 * Three sources, in order: what the visitor picked (session), what the account
 * stored, then the browser's Accept-Language, then the app default. The picker
 * writes the first two, so the choice survives a reload and follows the person
 * to another device.
 */
final class SetLocale
{
    public const SUPPORTED = ['ar', 'en'];

    public const COOKIE = 'locale';

    public function handle(Request $request, Closure $next): Response
    {
        // The visitor's pick, then the account's, then the shop's default.
        // The browser's Accept-Language is deliberately not consulted: a shop
        // that writes in Arabic would flip to English for anyone whose phone is
        // set that way, and the switch in the header is one tap.
        $locale = $request->session()->get('locale')
            ?? $request->user()?->locale
            ?? config('app.locale');

        if (! in_array($locale, self::SUPPORTED, true)) {
            $locale = config('app.locale');
        }

        app()->setLocale($locale);
        // Dates, money words and "2 minutes ago" all follow the same locale.
        \Carbon\Carbon::setLocale($locale);

        return $next($request);
    }

}
