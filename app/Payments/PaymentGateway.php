<?php

namespace App\Payments;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Request;

/**
 * Every gateway speaks this contract, so the checkout flow and the webhook
 * handler never learn a provider's quirks. A driver is responsible for:
 *
 *  - opening a checkout the shopper can pay in,
 *  - verifying that an incoming webhook really came from that gateway,
 *  - turning the gateway's payload into one normalised PaymentEvent,
 *  - refunding a settled payment.
 */
interface PaymentGateway
{
    /** Stable key used in routes, config and the payments table. */
    public function key(): string;

    /** Human label shown at checkout. */
    public function label(): string;

    /** False when the merchant credentials for this gateway are missing. */
    public function isConfigured(): bool;

    /** Opens a payment for the order and returns where to send the shopper. */
    public function createCheckout(Order $order): CheckoutSession;

    /** Verifies the signature and normalises the payload. Throws InvalidWebhookSignatureException. */
    public function parseWebhook(Request $request): PaymentEvent;

    /** Asks the gateway to refund an amount in minor units. */
    public function refund(Payment $payment, int $amountMinor): void;

    /**
     * Checks the configured credentials against the provider.
     * Returns true when the provider answered and the keys are accepted.
     */
    public function testConnection(): bool;
}
