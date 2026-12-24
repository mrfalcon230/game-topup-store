<?php

namespace App\Http\Middleware;

use App\Exceptions\IdempotencyConflictException;
use App\Exceptions\MissingIdempotencyKeyException;
use App\Models\IdempotencyKey;
use Closure;
use Illuminate\Database\QueryException;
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

    /**
     * The same key written twice at the same moment: PostgreSQL reports 23505,
     * SQLite says the column is not unique, MySQL says duplicate entry. All
     * three mean "this request is already in flight".
     */
    private function isDuplicateKey(QueryException $e): bool
    {
        $message = $e->getMessage();

        return ($e->getCode() === '23505')
            || str_contains($message, 'idempotency_keys_user_id_key_unique')
            || str_contains($message, 'UNIQUE constraint failed: idempotency_keys')
            || str_contains($message, 'Duplicate entry');
    }

    private function inProgress(): JsonResponse
    {
        return new JsonResponse([
            'message' => 'الطلب ده بيتنفذ حالياً، استنى لحظة وكرر بنفس المفتاح.',
            'code' => 'request_in_progress',
        ], 409);
    }

    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header('Idempotency-Key');

        if (! is_string($key) || trim($key) === '') {
            throw new MissingIdempotencyKeyException;
        }

        $key = trim($key);
        $hash = hash('sha256', $request->getContent());
        // Reseller requests authenticate through the API-key guard, so fall
        // back to it when the session guard has no user.
        $userId = ($request->user() ?? $request->user('api-key'))->id;

        try {
            $existing = IdempotencyKey::query()
                ->where('user_id', $userId)
                ->where('key', $key)
                ->first();
        } catch (QueryException $e) {
            // Two identical requests can race here; the unique index is what
            // settles it, and the loser gets the same answer as any retry.
            if ($this->isDuplicateKey($e)) {
                return $this->inProgress();
            }

            throw $e;
        }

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

        // The reservation row is a write like any other: under a burst of
        // retries it can lose the race for the write lock, so retry it instead
        // of returning a 500 to the client.
        try {
            $record = retry(
                times: 6,
                callback: fn (): IdempotencyKey => IdempotencyKey::create([
                    'user_id' => $userId,
                    'key' => $key,
                    'request_hash' => $hash,
                    'expires_at' => now()->addHours(self::TTL_HOURS),
                ]),
                sleepMilliseconds: fn (int $attempt): int => $attempt * 100,
                when: fn (\Throwable $e): bool => $e instanceof QueryException
                    && str_contains($e->getMessage(), 'database is locked'),
            );
        } catch (QueryException $e) {
            // Ten requests can arrive with one key at the same instant; the
            // unique index picks a winner and this branch is a loser. That is
            // a retry, not a server error: replay the winner's answer when it
            // has one, and say "still running" while it does not.
            if (! $this->isDuplicateKey($e)) {
                throw $e;
            }

            $winner = IdempotencyKey::query()
                ->where('user_id', $userId)
                ->where('key', $key)
                ->first();

            if ($winner === null || $winner->response_code === null) {
                return $this->inProgress();
            }

            if (! hash_equals($winner->request_hash, $hash)) {
                throw new IdempotencyConflictException;
            }

            return new JsonResponse(
                json_decode((string) $winner->response_body, true),
                $winner->response_code,
                ['Idempotent-Replay' => 'true'],
            );
        }

        $response = $next($request);

        $record->update([
            'response_code' => $response->getStatusCode(),
            'response_body' => $response->getContent(),
        ]);

        return $response;
    }
}
