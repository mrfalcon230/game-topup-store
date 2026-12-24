<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline browser hardening. The CSP is strict about where scripts and frames
 * may come from; 'unsafe-eval' is the one concession, and the reason sits on the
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
                // 'unsafe-eval' is required by the Alpine build in
                // resources/js/app.js: it compiles x-data expressions with the
                // Function constructor, and the cart and checkout panels are
                // driven by them. Alpine's CSP build evaluates without eval and
                // this token goes away when that build is adopted. Inline
                // scripts stay forbidden, which is the part that stops an
                // injected <script> from running.
                "script-src 'self' 'unsafe-eval' 'nonce-{$nonce}'",
                "form-action 'self'",
                "frame-ancestors 'none'",
                "base-uri 'self'",
            ]));
        }

        return $response;
    }
}
