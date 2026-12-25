<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Payments\PaymentGatewayManager;
use App\Services\PaymentService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentWebhookController extends Controller
{
    public function __invoke(Request $request, string $provider, PaymentGatewayManager $gateways, PaymentService $payments): JsonResponse
    {
        abort_unless(is_array(json_decode($request->getContent(), true)), 400, 'The webhook body must be JSON.');
        abort_unless($gateways->has($provider), 404, 'Unknown payment gateway.');

        // A gateway that is not configured must not even be reachable: 404, the
        // same answer an unknown provider gets. Anything else tells a prober
        // that this path exists and is worth attacking.
        abort_unless($gateways->driver($provider)->isConfigured(), 404, 'Unknown payment gateway.');

        $event = $gateways->driver($provider)->parseWebhook($request);

        try {
            $payment = $payments->settle($event);
        } catch (ModelNotFoundException) {
            // The event is signed but names an order we do not have. Say so in
            // one sentence, without naming a model class to the caller.
            return response()->json(['message' => 'الطلب غير موجود.'], 404);
        }

        return response()->json([
            'received' => true,
            'event_id' => $payment->provider_event_id,
            'status' => $payment->status->value,
        ], 202);
    }
}
