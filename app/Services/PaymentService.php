<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\OrderPaid;
use App\Exceptions\InvalidOrderTransitionException;
use App\Jobs\FulfillOrder;
use App\Models\AdminAlert;
use App\Models\Order;
use App\Models\Payment;
use App\Payments\PaymentEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Everything that touches a payment: opening a checkout, and settling the
 * gateway's webhook. The webhook is the only place an order becomes paid, and
 * it is idempotent because gateways retry.
 */
class PaymentService
{
    public function startCheckout(Order $order, ?string $gateway = null): Payment
    {
        if ($order->status !== OrderStatus::Pending) {
            throw InvalidOrderTransitionException::between($order->status, OrderStatus::Paid);
        }

        return $order->payment()->firstOrCreate(
            ['order_id' => $order->id],
            [
                'provider' => $gateway ?? config('payments.default'),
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

        $payment = DB::transaction(function () use ($order): Payment {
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

        // Announced only once the money is really recorded.
        OrderPaid::dispatch($order->refresh());

        return $payment;
    }

    /**
     * Settles a payment from a gateway event that has already been verified by
     * that gateway's driver.
     */
    public function settle(PaymentEvent $event): Payment
    {
        $provider = $event->gateway;
        $payload = $event->raw;
        $order = Order::query()->where('reference', $event->orderReference)->firstOrFail();

        /** @var array{0: Payment, 1: bool} $result */
        $result = DB::transaction(function () use ($provider, $payload, $order, $event): array {
            // A redelivered event: it already settled this order once.
            $alreadyProcessed = Payment::query()
                ->where('provider_event_id', $event->eventId)
                ->first();

            if ($alreadyProcessed !== null) {
                return [$alreadyProcessed, false];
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
                'provider_reference' => $event->paymentReference ?? $payment->provider_reference,
                'provider_event_id' => $event->eventId,
                'amount_minor' => $event->amountMinor ?: $order->total_minor,
                'currency' => $order->currency,
                'payload' => $payload,
            ])->save();

            $paidNow = false;

            if ($event->succeeded()) {
                $payment->update(['status' => PaymentStatus::Succeeded, 'paid_at' => now()]);

                if ($order->status->canTransitionTo(OrderStatus::Paid)) {
                    $order->update(['status' => OrderStatus::Paid, 'paid_at' => now()]);
                    FulfillOrder::dispatch($order);
                    $paidNow = true;
                }
            } else {
                $payment->update(['status' => PaymentStatus::Failed]);

                app(AlertService::class)->raise(
                    AdminAlert::TYPE_PAYMENT_FAILED,
                    'دفعة فشلت: '.$order->reference,
                    'البوابة '.$provider.' رجّعت فشل.',
                    ['order_id' => $order->id, 'provider' => $provider],
                );
            }

            return [$payment, $paidNow];
        });

        [$payment, $paidNow] = $result;

        if ($paidNow) {
            OrderPaid::dispatch($order->refresh());
        }

        return $payment;
    }
}
