<?php

namespace App\Http\Middleware;

use App\Support\ApiKeyContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A key only reaches the endpoints its scopes cover.
 */
class EnsureApiScope
{
    public function __construct(private readonly ApiKeyContext $context) {}

    public function handle(Request $request, Closure $next, string ...$scopes): Response
    {
        $key = $this->context->key();

        if ($key === null) {
            return response()->json(['message' => 'مفتاح API مطلوب.', 'code' => 'missing_key'], 401);
        }

        foreach ($scopes as $scope) {
            if (! $key->hasScope($scope)) {
                return response()->json([
                    'message' => 'المفتاح ده مش مسموح له بالعملية دي.',
                    'code' => 'missing_scope',
                    'required_scope' => $scope,
                ], 403);
            }
        }

        return $next($request);
    }
}
