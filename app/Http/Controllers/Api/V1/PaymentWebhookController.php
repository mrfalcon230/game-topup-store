<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentWebhookController extends Controller
{
    public function __invoke(Request $request, string $provider, PaymentService $payments): JsonResponse
    {
        $payload = json_decode($request->getContent(), true);

        abort_unless(is_array($payload), 400, 'The webhook body must be JSON.');

        $payment = $payments->handleWebhook(
            $provider,
            $request->getContent(),
            $request->header('X-Signature'),
            $payload,
        );

        return response()->json([
            'received' => true,
            'event_id' => $payment->provider_event_id,
            'status' => $payment->status->value,
        ], 202);
    }
}
