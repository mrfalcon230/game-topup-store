<?php

namespace App\Http\Middleware;

use App\Exceptions\IdempotencyConflictException;
use App\Exceptions\MissingIdempotencyKeyException;
use App\Models\IdempotencyKey;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Makes POST requests safe to retry. The client sends an Idempotency-Key
 * header; the first response is stored and replayed verbatim for the same key
 * and body, while a different body under the same key is rejected.
 */
class EnsureIdempotencyKey
{
    private const TTL_HOURS = 24;

    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header('Idempotency-Key');

        if (! is_string($key) || trim($key) === '') {
            throw new MissingIdempotencyKeyException;
        }

        $key = trim($key);
        $hash = hash('sha256', $request->getContent());
        $userId = $request->user()->id;

        $existing = IdempotencyKey::query()
            ->where('user_id', $userId)
            ->where('key', $key)
            ->first();

        if ($existing !== null) {
            if (! hash_equals($existing->request_hash, $hash)) {
                throw new IdempotencyConflictException;
            }

            if ($existing->response_code === null) {
                return new JsonResponse([
                    'message' => 'A request with this Idempotency-Key is still being processed.',
                    'code' => 'request_in_progress',
                ], 409);
            }

            return new JsonResponse(
                json_decode((string) $existing->response_body, true),
                $existing->response_code,
                ['Idempotent-Replay' => 'true'],
            );
        }

        $record = IdempotencyKey::create([
            'user_id' => $userId,
            'key' => $key,
            'request_hash' => $hash,
            'expires_at' => now()->addHours(self::TTL_HOURS),
        ]);

        $response = $next($request);

        $record->update([
            'response_code' => $response->getStatusCode(),
            'response_body' => $response->getContent(),
        ]);

        return $response;
    }
}
