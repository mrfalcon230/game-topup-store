<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline browser hardening. The CSP is strict about where scripts and frames
 * may come from.
 * line that grants it.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        // One nonce per response: the product page carries its structured data
        // in an inline <script type="application/ld+json">, and the CSP would
        // block it without this. The nonce is minted before the response is
        // built so the view can print it.
        $nonce = base64_encode(random_bytes(16));
        $request->attributes->set('csp_nonce', $nonce);

        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'geolocation=(), microphone=(), camera=()');
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        if (! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', implode('; ', [
                "default-src 'self'",
                "img-src 'self' data: blob:",
                "style-src 'self' 'unsafe-inline'",
                // No 'unsafe-eval': nothing on the site compiles code at runtime
                // any more, so the browser can refuse it everywhere.
                "script-src 'self' 'nonce-{$nonce}'",
                "form-action 'self'",
                "frame-ancestors 'none'",
                "base-uri 'self'",
            ]));
        }

        return $response;
    }
}
