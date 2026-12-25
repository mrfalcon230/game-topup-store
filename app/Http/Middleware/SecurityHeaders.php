<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser hardening, on every response the application produces — pages, API
 * JSON, error pages and redirects alike.
 *
 * Measured, not assumed: `security/measure-headers.sh` fails the build if any of
 * these is missing from any page, and SecurityHeadersTest checks the same thing
 * from inside the framework.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        // One nonce per response: the product page carries its structured data
        // in an inline <script type="application/ld+json">, and the CSP would
        // block it without this. Minted before the response is built so the
        // view can print it.
        $nonce = base64_encode(random_bytes(16));
        $request->attributes->set('csp_nonce', $nonce);

        $response = $next($request);

        // The PHP build announces its version; a shop has no reason to.
        $response->headers->remove('X-Powered-By');

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'geolocation=(), microphone=(), camera=(), payment=(), usb=()');
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        // Nothing on this site is meant to be embedded by another origin: an
        // image, a JSON reply, a font. Without this, another site can pull our
        // catalogue images and JSON and show them as its own.
        $response->headers->set('Cross-Origin-Resource-Policy', 'same-origin');
        $response->headers->set('X-Permitted-Cross-Domain-Policies', 'none');
        // The old XSS auditor guesses and can itself be turned into a bug; the
        // CSP is the real defence. `0` turns the auditor off explicitly.
        $response->headers->set('X-XSS-Protection', '0');

        // Only over https: HSTS on a plain-http response is ignored at best, and
        // `upgrade-insecure-requests` would send local http development at https
        // and break it. A shop that takes money must not be downgradeable, so in
        // production (TLS) both are always on.
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        if (! $response->headers->has('Content-Security-Policy')) {
            $csp = [
                "default-src 'self'",
                "script-src 'self' 'nonce-{$nonce}'",
                "style-src 'self' 'unsafe-inline'",
                "img-src 'self' data: blob:",
                "font-src 'self' data:",
                "connect-src 'self'",
                // Nothing on the site embeds a frame, and no gateway is framed:
                // Paymob is a top-level redirect, not an iframe.
                "frame-src 'none'",
                "frame-ancestors 'none'",
                // Plugins are how a PDF viewer or a Flash-era object smuggles
                // script in. There is no plugin content here.
                "object-src 'none'",
                "form-action 'self'",
                "base-uri 'self'",
            ];

            if ($request->isSecure()) {
                $csp[] = 'upgrade-insecure-requests';
            }

            $response->headers->set('Content-Security-Policy', implode('; ', $csp));
        }

        return $response;
    }
}
