<?php

namespace App\Addons\Http;

use App\Addons\AddonManager;
use App\Addons\Hooks;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Prints what addons put on the storefront.
 *
 * The storefront layout belongs to the store, not to an addon, so an addon is
 * not given the right to rewrite it. Instead the finished page is handed over
 * here and the two storefront hooks decide what goes just before </head> and
 * just before </body>. With no addon listening, the response is returned
 * untouched.
 */
class InjectAddonHtml
{
    public function __construct(private readonly AddonManager $addons) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $this->shouldTouch($request, $response)) {
            return $response;
        }

        $registry = $this->addons->hooks();
        $head = $registry->hasListeners(Hooks::STOREFRONT_HEAD)
            ? $this->addons->render(Hooks::STOREFRONT_HEAD, ['request' => $request])
            : '';
        $footer = $registry->hasListeners(Hooks::STOREFRONT_FOOTER)
            ? $this->addons->render(Hooks::STOREFRONT_FOOTER, ['request' => $request])
            : '';

        if ($head === '' && $footer === '') {
            return $response;
        }

        $html = (string) $response->getContent();

        if ($head !== '') {
            $html = $this->before($html, '</head>', $head);
        }

        if ($footer !== '') {
            $html = $this->before($html, '</body>', $footer);
        }

        $response->setContent($html);

        return $response;
    }

    private function shouldTouch(Request $request, Response $response): bool
    {
        if (! $request->isMethod('GET') || $request->ajax() || $request->expectsJson()) {
            return false;
        }

        if ($response->getStatusCode() !== 200) {
            return false;
        }

        $type = (string) $response->headers->get('Content-Type', '');

        if (! str_contains(strtolower($type), 'text/html')) {
            return false;
        }

        $content = $response->getContent();

        return is_string($content) && $content !== '' && str_contains(strtolower($content), '</head>');
    }

    private function before(string $html, string $needle, string $insert): string
    {
        $position = stripos($html, $needle);

        if ($position === false) {
            return $html;
        }

        return substr($html, 0, $position).$insert."\n".substr($html, $position);
    }
}
