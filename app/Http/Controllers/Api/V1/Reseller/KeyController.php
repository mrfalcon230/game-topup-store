<?php

namespace App\Http\Controllers\Api\V1\Reseller;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Support\ApiKeyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A reseller manages its own keys: list, create, rotate, revoke. Every action is
 * limited to keys owned by the account behind the request, a new key can never
 * carry a scope the caller does not already have, and there is a cap on how
 * many can be active at once.
 */
class KeyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $keys = ApiKey::query()
            ->where('user_id', $request->user()->id)
            ->latest('id')
            ->get()
            ->map(fn (ApiKey $key): array => $this->present($key));

        return response()->json([
            'data' => $keys,
            'meta' => [
                'active' => ApiKey::activeCountFor($request->user()),
                'max_active' => ApiKey::MAX_ACTIVE_PER_USER,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $caller = app(ApiKeyContext::class)->key();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'scopes' => ['required', 'array', 'min:1'],
            'scopes.*' => [Rule::in(ApiKey::SCOPES)],
            'rate_limit_per_minute' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ]);

        $this->assertWithinLimit($request);

        // No privilege escalation: a key can only be as powerful as the one that
        // created it.
        $granted = array_values(array_intersect($validated['scopes'], $caller?->scopes ?? []));

        if (count($granted) !== count($validated['scopes'])) {
            return response()->json([
                'message' => 'مينفعش تعمل مفتاح بصلاحيات أكبر من المفتاح اللي بتستخدمه.',
                'code' => 'scope_escalation',
            ], 403);
        }

        [$key, $plain] = ApiKey::issue(
            $request->user(),
            $validated['name'],
            $granted,
            (int) ($validated['rate_limit_per_minute'] ?? 120),
        );

        return response()->json([
            'key' => $this->present($key),
            'plain_key' => $plain,
            'message' => 'احفظ المفتاح — مش هيظهر تاني.',
        ], 201);
    }

    public function rotate(Request $request, int $key): JsonResponse
    {
        $existing = ApiKey::query()
            ->where('user_id', $request->user()->id)
            ->whereNull('revoked_at')
            ->findOrFail($key);

        [$fresh, $plain] = $existing->rotate();

        return response()->json([
            'revoked_id' => $existing->id,
            'key' => $this->present($fresh),
            'plain_key' => $plain,
            'message' => 'المفتاح القديم اتلغى فورًا، وده الجديد. احفظه — مش هيظهر تاني.',
        ]);
    }

    public function destroy(Request $request, int $key): JsonResponse
    {
        $existing = ApiKey::query()
            ->where('user_id', $request->user()->id)
            ->findOrFail($key);

        $existing->forceFill(['revoked_at' => now()])->save();

        return response()->json(['message' => 'المفتاح اتلغى.', 'id' => $existing->id]);
    }

    private function assertWithinLimit(Request $request): void
    {
        if (ApiKey::activeCountFor($request->user()) >= ApiKey::MAX_ACTIVE_PER_USER) {
            throw ValidationException::withMessages([
                'name' => 'وصلت للحد الأقصى '.ApiKey::MAX_ACTIVE_PER_USER.' مفاتيح نشطة. الغِ مفتاح قبل ما تعمل واحد جديد.',
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function present(ApiKey $key): array
    {
        return [
            'id' => $key->id,
            'name' => $key->name,
            'prefix' => $key->prefix.'…',
            'scopes' => $key->scopes,
            'rate_limit_per_minute' => $key->rate_limit_per_minute,
            'last_used_at' => $key->last_used_at?->toIso8601String(),
            'last_used_ip' => $key->last_used_ip,
            'active' => ! $key->isRevoked(),
            'created_at' => $key->created_at?->toIso8601String(),
        ];
    }
}
