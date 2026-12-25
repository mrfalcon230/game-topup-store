<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Support\PlayerId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use PlayerVerify\Contracts\PlayerIdVerifier;

/**
 * «اتأكد من الـID» next to the ID field on the cart.
 *
 * The button exists because a typo in a player ID sends someone else's account
 * the credit and there is no way back. What it must never do is refuse a real
 * account: a provider that is blocked, rate limited or simply unsure answers
 * UNVERIFIED, the buyer carries on to checkout, and the order is flagged for a
 * human to look at before the top-up. Only a provider that actually knows the
 * answer (trustsNegative) can produce «الحساب مش موجود».
 */
final class PlayerIdController extends Controller
{
    public function verify(Request $request, PlayerIdVerifier $verifier): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'player_id' => ['required', 'string', 'max:32'],
        ]);

        $product = Product::query()->active()->find($data['product_id']);

        if (! $product || ! $product->isPlayerId()) {
            return response()->json(['state' => 'unknown', 'message' => ''], 422);
        }

        $playerId = PlayerId::normalize($data['player_id']);
        $problem = PlayerId::problem($playerId, $product->player_id_min, $product->player_id_max);

        if ($problem !== null) {
            return response()->json(['state' => 'invalid', 'message' => $problem]);
        }

        $result = $verifier->verify($this->gameFor($product), $playerId);

        return response()->json([
            'state' => match ($result['code']) {
                'SUCCESS' => 'verified',
                'NOT_FOUND' => 'not_found',
                // Everything else is "we do not know", and that is not a refusal.
                default => 'unverified',
            },
            'nickname' => $result['nickname'],
            'message' => $this->arabic((string) $result['code'], (string) $result['message'], $result['nickname']),
            'provider' => $result['provider'],
            'cached' => (bool) $result['cached'],
        ]);
    }

    /** The product's platform slug, mapped to the verifier's game codes. */
    private function gameFor(Product $product): string
    {
        $slug = strtolower((string) preg_replace('/[^a-z0-9]/i', '', (string) $product->platform));

        return match (true) {
            str_contains($slug, 'freefire') || $slug === 'ff' => 'freefire',
            str_contains($slug, 'pubg') => 'pubgmobile',
            default => $slug,
        };
    }

    /**
     * The package answers in English. The shop talks in Arabic, so the three
     * states the buyer can see are written here and nowhere else.
     */
    private function arabic(string $code, string $fallback, ?string $nickname): string
    {
        return match ($code) {
            'SUCCESS' => $nickname !== null ? 'الاسم في اللعبة: '.$nickname : 'الـID موجود.',
            'NOT_FOUND' => 'لا يوجد حساب بهذا المعرّف. تأكد منه قبل الدفع.',
            'INVALID_INPUT' => 'المعرّف أرقام فقط، من ٦ إلى ١٥ رقمًا.',
            'UNVERIFIED', 'RATE_LIMITED', 'BLOCKED', 'ALL_PROVIDERS_FAILED' => 'لا يمكننا التحقق من المعرّف الآن. أكمل عاديًا وسنراجعه قبل التنفيذ.',
            default => $fallback !== '' ? $fallback : 'لا يمكننا التحقق من المعرّف الآن.',
        };
    }
}
