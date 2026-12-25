<?php

namespace App\Http\Middleware;

use App\Support\Locales;
use Carbon\Carbon;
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
    /** @deprecated Read \App\Support\Locales::codes(): a language exists
     *  because lang/<code> exists, not because it is listed here. */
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

        if (! Locales::supported($locale)) {
            $locale = config('app.locale');
        }

        app()->setLocale($locale);
        // The page direction follows the language: fa and ur are right to left
        // as well, and a Latin language is not.
        config(['app.dir' => Locales::isRtl($locale) ? 'rtl' : 'ltr']);
        // Dates, money words and "2 minutes ago" all follow the same locale.
        Carbon::setLocale($locale);

        return $next($request);
    }
}
