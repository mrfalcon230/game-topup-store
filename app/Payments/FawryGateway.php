<?php

namespace App\Payments;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Fawry (Egypt: FawryPay reference numbers, wallets, cards).
 *
 * Fawry's integration guide is issued per merchant, and the charge signature is
 * composed from merchant code + merchant ref + customer profile + payment
 * method + amount + security key. The exact composition could not be verified
 * from public documentation at build time (the developer portal did not
 * respond), so this driver is deliberately inert: it is here to show the shape,
 * and it refuses to run until the composition is confirmed against the
 * merchant's own Fawry document.
 */
class FawryGateway implements PaymentGateway
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(private readonly array $config) {}

    public function key(): string
    {
        return 'fawry';
    }

    public function label(): string
    {
        return 'Fawry — كود دفع أو محفظة';
    }

    public function isConfigured(): bool
    {
        return filled($this->config['merchant_code'] ?? null)
            && filled($this->config['security_key'] ?? null)
            && filled($this->config['signature_verified'] ?? false);
    }

    public function createCheckout(Order $order): CheckoutSession
    {
        throw new RuntimeException('Fawry is not enabled: merchant code, security key, and a confirmed signature composition are required.');
    }

    public function parseWebhook(Request $request): PaymentEvent
    {
        throw new RuntimeException('Fawry webhook verification is not implemented: confirm the signature composition with Fawry.');
    }

    public function refund(Payment $payment, int $amountMinor): void
    {
        throw new RuntimeException('Fawry refunds are not implemented.');
    }

    public function testConnection(): bool
    {
        return false;
    }
}
