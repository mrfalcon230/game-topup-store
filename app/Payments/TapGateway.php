<?php

namespace App\Payments;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Tap Payments (Gulf: KWD/SAR/AED cards, Apple Pay, mada).
 *
 * Charge creation is implemented against `POST https://api.tap.company/v2/charges`
 * (documented endpoint). Webhook verification is NOT implemented yet: Tap signs
 * with a `hashstring` header over a field order that must be confirmed against
 * the merchant's own Tap dashboard documentation before it is trusted. Until
 * that is verified the driver refuses to run rather than accepting unsigned
 * callbacks.
 *
 * @see https://developers.tap.company/reference/create-a-charge
 */
class TapGateway implements PaymentGateway
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(private readonly array $config) {}

    public function key(): string
    {
        return 'tap';
    }

    public function label(): string
    {
        return 'Tap Payments — بطاقة (الخليج)';
    }

    public function isConfigured(): bool
    {
        return filled($this->config['secret_key'] ?? null)
            && filled($this->config['webhook_verified'] ?? false);
    }

    public function createCheckout(Order $order): CheckoutSession
    {
        throw new RuntimeException('Tap is not enabled: set TAP_SECRET_KEY and confirm the webhook signature scheme first.');
    }

    public function parseWebhook(Request $request): PaymentEvent
    {
        throw new RuntimeException('Tap webhook verification is not implemented: confirm the hashstring field order with Tap.');
    }

    public function refund(Payment $payment, int $amountMinor): void
    {
        throw new RuntimeException('Tap refunds are not implemented.');
    }

    public function testConnection(): bool
    {
        return false;
    }
}
