<?php

namespace App\Http\Controllers\Api\V1\Reseller;

use App\Http\Controllers\Controller;
use App\Models\ResellerWebhook;
use App\Support\ApiKeyContext;
use App\Support\WebhookUrlGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A reseller registers where we should POST catalog events. The secret is
 * returned once, when the endpoint is created, so they can verify signatures.
 */
class WebhookController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $hooks = ResellerWebhook::query()
            ->where('user_id', $request->user()->id)
            ->withCount('deliveries')
            ->latest('id')
            ->get();

        return response()->json(['data' => $hooks]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'url' => ['required', 'url', 'max:255'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => [Rule::in(ResellerWebhook::EVENTS)],
        ]);

        // The URL is posted to by this server, so it must never point back
        // inside our own network. Refused here, before the row exists.
        if ($problem = WebhookUrlGuard::problem($validated['url'])) {
            throw ValidationException::withMessages(['url' => $problem]);
        }

        $secret = ResellerWebhook::makeSecret();

        $hook = ResellerWebhook::query()->create([
            'api_key_id' => app(ApiKeyContext::class)->key()?->id,
            'user_id' => $request->user()->id,
            'url' => $validated['url'],
            'events' => $validated['events'],
            'secret' => $secret,
            'active' => true,
        ]);

        return response()->json([
            'webhook' => $hook,
            // Shown once: it signs every delivery.
            'secret' => $secret,
            'message' => 'احفظ الـsecret — هو اللي بيتحقق بيه من توقيع كل إرسال.',
        ], 201);
    }

    public function destroy(Request $request, ResellerWebhook $webhook): JsonResponse
    {
        abort_unless($webhook->user_id === $request->user()->id, 403);

        $webhook->forceFill(['active' => false])->save();

        return response()->json(['message' => 'الـwebhook اتوقف.', 'id' => $webhook->id]);
    }
}
