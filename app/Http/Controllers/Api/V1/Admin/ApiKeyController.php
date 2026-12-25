<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Issuing and revoking reseller keys. The plain key is returned exactly once,
 * in the creation response, and can never be read back.
 */
class ApiKeyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $keys = ApiKey::query()
            ->with('user:id,name,email')
            ->when($request->boolean('active'), fn ($query) => $query->whereNull('revoked_at'))
            ->latest('id')
            ->paginate(25);

        return response()->json($keys);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'scopes' => ['required', 'array', 'min:1'],
            'scopes.*' => [Rule::in(ApiKey::SCOPES)],
            'rate_limit_per_minute' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ]);

        [$key, $plain] = ApiKey::issue(
            User::query()->findOrFail($validated['user_id']),
            $validated['name'],
            $validated['scopes'],
            (int) ($validated['rate_limit_per_minute'] ?? 120),
        );

        return response()->json([
            'key' => $key,
            // Shown once. Nothing can recover it later.
            'plain_key' => $plain,
            'message' => 'احفظ المفتاح ده — مش هيظهر تاني.',
        ], 201);
    }

    public function destroy(ApiKey $apiKey): JsonResponse
    {
        $apiKey->forceFill(['revoked_at' => now()])->save();

        return response()->json(['message' => 'المفتاح اتقفل.', 'id' => $apiKey->id]);
    }
}
