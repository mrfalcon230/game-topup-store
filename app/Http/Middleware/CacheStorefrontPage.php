<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use App\Services\CatalogCache;
use App\Services\CurrencyService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves the public catalog pages from cache.
 *
 * A thousand visitors looking at the same six products should not be a thousand
 * sets of database queries. Only anonymous GETs of the catalog are cached; the
 * CSRF token is swapped for a placeholder while rendering and put back per
 * visitor when the page is served, so a cached form never carries someone
 * else's token.
 *
 * The page's CSP nonce is rewritten the same way. The nonce is generated per
 * response, so a cached copy carried the first visitor's nonce while the header
 * carried a fresh one, and every inline script on a cached page was blocked:
 * the theme a visitor picked never came back after a reload, and the product
 * page lost its structured data.
 */
class CacheStorefrontPage
{
    private const PLACEHOLDER = 'cached-page-token';

    private const TTL_SECONDS = 60;

    public function __construct(
        private readonly CatalogCache $catalog,
        private readonly CurrencyService $currencies,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->shouldCache($request)) {
            $response = $next($request);
            $response->headers->set('X-Catalog-Cache', 'bypass');

            return $response;
        }

        $key = $this->key($request);
        $cached = cache()->get($key);

        if (is_string($cached)) {
            return response($this->restoreToken($request, $cached), 200, [
                'Content-Type' => 'text/html; charset=UTF-8',
                'X-Catalog-Cache' => 'hit',
            ]);
        }

        $real = $request->session()->token();
        $request->session()->put('_token', self::PLACEHOLDER);

        $response = $next($request);

        $request->session()->put('_token', $real);

        if ($response->getStatusCode() === 200) {
            // The cached copy keeps the placeholder; this visitor gets their own
            // token back before the page leaves the server.
            $html = (string) $response->getContent();
            cache()->put($key, $html, self::TTL_SECONDS);
            $response->setContent($this->restoreToken($request, $html));
        }

        $response->headers->set('X-Catalog-Cache', 'miss');

        return $response;
    }

    private function shouldCache(Request $request): bool
    {
        return $request->isMethod('GET')
            && ! $request->user()
            && $request->routeIs('store.index', 'store.show')
            && cache()->get(CatalogCache::ENABLED_KEY, true) !== false;
    }

    private function key(Request $request): string
    {
        // Everything that changes the HTML without changing the URL belongs in
        // the key. The language lives in the session, so without it the first
        // visitor's language was served to everyone who followed.
        return implode(':', [
            'storefront-page',
            app()->getLocale(),
            // The shop's theme is a setting, not a URL, so a page cached under
            // the old one would keep painting the old colours after the owner
            // changed it.
            (string) ($request->query('theme') ?? Setting::get('theme', config('themes.default', 'classic'))),
            $this->catalog->version(),
            $this->currencies->current()->value,
            sha1($request->fullUrl()),
        ]);
    }

    private function restoreToken(Request $request, string $html): string
    {
        $html = str_replace(self::PLACEHOLDER, (string) $request->session()->token(), $html);

        $nonce = (string) $request->attributes->get('csp_nonce');

        if ($nonce !== '') {
            // Whatever nonce the cached copy was rendered with is replaced by
            // the one this response's header will carry.
            $html = (string) preg_replace('/nonce="[^"]*"/', 'nonce="'.$nonce.'"', $html);
        }

        return $html;
    }
}
