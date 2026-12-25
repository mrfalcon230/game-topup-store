<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\OrderPaid;
use App\Exceptions\InvalidOrderTransitionException;
use App\Exceptions\InvalidPaymentEventException;
use App\Exceptions\PaymentAmountMismatchException;
use App\Jobs\FulfillOrder;
use App\Models\AdminAlert;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAmountMismatch;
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
        $payment = DB::transaction(function () use ($order): Payment {
            // Lock the order row first: ten concurrent callbacks must produce
            // one payment row and one event, not ten. The status is read again
            // after the lock, because the copy on the model may be stale.
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->canTransitionTo(OrderStatus::Paid)) {
                throw InvalidOrderTransitionException::between($locked->status, OrderStatus::Paid);
            }

            $order->setRawAttributes($locked->getAttributes(), true);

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
        if (trim((string) $event->eventId) === '') {
            // An empty id makes every later payment look like a redelivery of
            // this one: the first is stored under '' and the rest are treated
            // as duplicates and never settle. Refuse it and let the gateway
            // send a proper event.
            throw InvalidPaymentEventException::missingId();
        }

        $provider = $event->gateway;
        $payload = $event->raw;
        $order = Order::query()->where('reference', $event->orderReference)->firstOrFail();

        // The signature proves who sent the event, not that the buyer paid the
        // right sum. Compare against the order before anything is written: a
        // gateway that says one piaster for a five-hundred-pound order must
        // leave the order pending and deliver nothing.
        // Only a succeeded event can move money, so only it is held to the
        // total; a failed one is recorded as failed and delivers nothing.
        if ($event->succeeded()) {
            $this->assertAmountMatches($order, $event);
        }

        /** @var array{0: Payment, 1: bool} $result */
        $result = DB::transaction(function () use ($provider, $payload, $order, $event): array {
            // One lock per order: a gateway that redelivers in parallel must
            // not open a second payment row or announce a second payment.
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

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
                'amount_minor' => (int) ($event->amountMinor ?? 0),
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
                } else {
                    // The money arrived for an order that can no longer be paid:
                    // the expiry sweep cancelled it while the shopper was still
                    // on the gateway page. The payment is recorded, nothing will
                    // deliver the code, and the shopper is owed a refund — so a
                    // human has to hear about it now, not discover it in a report.
                    app(AlertService::class)->raise(
                        AdminAlert::TYPE_PAID_AFTER_CANCEL,
                        'دفعة نجحت على طلب غير قابل للدفع: '.$order->reference,
                        'البوابة '.$provider.' أكدت الدفع وحالة الطلب '.$order->status->value.'. يحتاج استردادًا أو إعادة فتح.',
                        ['order_id' => $order->id, 'provider' => $provider, 'amount_minor' => $payment->amount_minor],
                    );
                }
            } else {
                $payment->update(['status' => PaymentStatus::Failed]);

                app(AlertService::class)->raise(
                    AdminAlert::TYPE_PAYMENT_FAILED,
                    'دفعة فشلت: '.$order->reference,
                    'أعادت البوابة '.$provider.' فشلًا.',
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

    /**
     * Refuses any event whose amount is not exactly the order's total.
     *
     * No tolerance at all: a missing amount, zero, a negative, a decimal that
     * does not land on a whole piaster, one piaster short or one over are all
     * the same answer. The attempt is recorded and the order is left untouched
     * so the seller can see someone trying it.
     */
    private function assertAmountMatches(Order $order, PaymentEvent $event): void
    {
        $expected = (int) $order->total_minor;
        $received = $event->amountMinor;

        // The same number in another currency is not the same money: 250.00 USD
        // and 250.00 EGP both arrive as 25000 minor units. A gateway that names
        // a different currency has not paid this order, whatever the digits say.
        if ($event->currency !== null && strtoupper($event->currency) !== $order->currency->value) {
            $this->recordMismatch($order, $event, $expected, $received, 'العملة غير مطابقة: قالت البوابة '.$event->currency.' والمطلوب '.$order->currency->value);

            throw new PaymentAmountMismatchException($expected, (int) ($received ?? 0));
        }

        if ($received !== null && $received > 0 && $received === $expected) {
            return;
        }

        $this->recordMismatch($order, $event, $expected, $received);

        throw new PaymentAmountMismatchException($expected, (int) ($received ?? 0));
    }

    /**
     * Keep the attempt and tell a human, whichever reason the check refused it.
     */
    private function recordMismatch(Order $order, PaymentEvent $event, int $expected, ?int $received, ?string $reason = null): void
    {
        PaymentAmountMismatch::create([
            'order_id' => $order->id,
            'order_reference' => $order->reference,
            'gateway' => $event->gateway,
            'event_id' => $event->eventId !== '' ? $event->eventId : null,
            'expected_minor' => $expected,
            'received_minor' => $received,
            'currency' => $order->currency?->value,
            'ip' => request()->ip(),
            'payload' => $event->raw,
        ]);

        app(AlertService::class)->raise(
            AdminAlert::TYPE_PAYMENT_FAILED,
            'دفعة بمبلغ مختلف: '.$order->reference,
            $reason ?? ('البوابة '.$event->gateway.' قالت '.(string) ($received ?? 'بدون مبلغ').' قرش والمطلوب '.$expected.' قرش. الطلب ما زال منتظرًا.'),
            ['order_id' => $order->id, 'expected_minor' => $expected, 'received_minor' => $received],
        );
    }
}
