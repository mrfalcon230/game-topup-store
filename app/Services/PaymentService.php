<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\InvalidOrderTransitionException;
use App\Exceptions\InvalidWebhookSignatureException;
use App\Jobs\FulfillOrder;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Everything that touches a payment: opening a checkout, and settling the
 * gateway's webhook. The webhook is the only place an order becomes paid, and
 * it is idempotent because gateways retry.
 */
class PaymentService
{
    public function startCheckout(Order $order): Payment
    {
        if ($order->status !== OrderStatus::Pending) {
            throw InvalidOrderTransitionException::between($order->status, OrderStatus::Paid);
        }

        return $order->payment()->firstOrCreate(
            ['order_id' => $order->id],
            [
                'provider' => config('payments.default'),
                'provider_reference' => 'pay_'.Str::lower(Str::random(20)),
                'amount_minor' => $order->total_minor,
                'currency' => $order->currency,
                'status' => PaymentStatus::Pending,
            ],
        );
    }

    /**
     * Settles an order that was paid outside the gateway (bank transfer, cash,
     * or a manual correction) and queues fulfillment.
     */
    public function markPaid(Order $order): Payment
    {
        if (! $order->status->canTransitionTo(OrderStatus::Paid)) {
            throw InvalidOrderTransitionException::between($order->status, OrderStatus::Paid);
        }

        return DB::transaction(function () use ($order): Payment {
            $payment = $order->payment()->firstOrCreate(
                ['order_id' => $order->id],
                [
                    'provider' => 'manual',
                    'provider_reference' => 'manual_'.Str::lower(Str::random(12)),
                    'amount_minor' => $order->total_minor,
                    'currency' => $order->currency,
                ],
            );

            $payment->update(['status' => PaymentStatus::Succeeded, 'paid_at' => now()]);
            $order->update(['status' => OrderStatus::Paid, 'paid_at' => now()]);

            FulfillOrder::dispatch($order);

            return $payment;
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function handleWebhook(string $provider, string $rawBody, ?string $signature, array $payload): Payment
    {
        $this->assertValidSignature($provider, $rawBody, $signature);

        $order = Order::query()->where('reference', $payload['order_reference'] ?? null)->firstOrFail();

        return DB::transaction(function () use ($provider, $payload, $order): Payment {
            // A redelivered event: it already settled this order once.
            $alreadyProcessed = Payment::query()
                ->where('provider_event_id', $payload['event_id'])
                ->first();

            if ($alreadyProcessed !== null) {
                return $alreadyProcessed;
            }

            // Settle the payment opened at checkout instead of creating a
            // second row for the same order.
            $payment = Payment::query()
                ->where('order_id', $order->id)
                ->whereNull('provider_event_id')
                ->latest('id')
                ->first()
                ?? new Payment(['order_id' => $order->id]);

            $payment->fill([
                'provider' => $provider,
                'provider_reference' => $payload['payment_reference'] ?? $payment->provider_reference,
                'provider_event_id' => $payload['event_id'],
                'amount_minor' => $payload['amount_minor'] ?? $order->total_minor,
                'currency' => $order->currency,
                'payload' => $payload,
            ])->save();

            if (($payload['status'] ?? null) === 'succeeded') {
                $payment->update(['status' => PaymentStatus::Succeeded, 'paid_at' => now()]);

                if ($order->status->canTransitionTo(OrderStatus::Paid)) {
                    $order->update(['status' => OrderStatus::Paid, 'paid_at' => now()]);
                    FulfillOrder::dispatch($order);
                }
            } else {
                $payment->update(['status' => PaymentStatus::Failed]);
            }

            return $payment;
        });
    }

    private function assertValidSignature(string $provider, string $rawBody, ?string $signature): void
    {
        $secret = config("payments.providers.{$provider}.secret");

        if (! is_string($secret) || $secret === '' || ! is_string($signature) || $signature === '') {
            throw new InvalidWebhookSignatureException;
        }

        $expected = hash_hmac('sha256', $rawBody, $secret);

        if (! hash_equals($expected, $signature)) {
            throw new InvalidWebhookSignatureException;
        }
    }
}
