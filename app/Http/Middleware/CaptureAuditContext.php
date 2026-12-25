<?php

namespace App\Http\Middleware;

use App\Support\AuditContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fills the audit context once per request, before anything can write an audit
 * row. Registered on both the web and the api group, after the session and the
 * auth middleware have run, so `$request->user()` is the real answer.
 */
class CaptureAuditContext
{
    public function __construct(private readonly AuditContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->context->capture($request);

        return $next($request);
    }
}
