<?php

namespace App\Jobs;

use App\Models\Order;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Notifies the merchant's own endpoint that an order was delivered. Signed with
 * the same HMAC scheme the API expects on inbound payment webhooks, so the two
 * sides share one verification rule.
 */
class SendOrderWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var array<int, int> */
    public array $backoff = [5, 15, 60, 180];

    public function __construct(public Order $order) {}

    public function handle(): void
    {
        $url = config('payments.outbound_webhook.url');

        if (! is_string($url) || $url === '') {
            Log::info('No outbound webhook configured, skipping', ['order' => $this->order->reference]);

            return;
        }

        $payload = [
            'event' => 'order.fulfilled',
            'order' => $this->order->reference,
            'status' => $this->order->status->value,
            'total_minor' => $this->order->total_minor,
            'currency' => $this->order->currency->value,
            'fulfilled_at' => $this->order->fulfilled_at?->toIso8601String(),
        ];

        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $secret = (string) config('payments.outbound_webhook.secret');

        $response = Http::withHeaders([
            'X-Signature' => hash_hmac('sha256', $body, $secret),
            'Content-Type' => 'application/json',
        ])->withBody($body, 'application/json')->post($url);

        if ($response->failed()) {
            // Throwing lets the queue retry with the backoff above.
            $response->throw();
        }
    }
}
