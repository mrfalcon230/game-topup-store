<?php

namespace App\Payments;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * A placeholder for a provider whose API documentation could not be verified at
 * build time. It exists so the inventory can list every gateway with an honest
 * reason, and so nobody can switch one on by filling in keys: the driver
 * refuses to run until a real implementation replaces it.
 */
class UnverifiedGateway implements PaymentGateway
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(private readonly array $config) {}

    public function key(): string
    {
        return (string) ($this->config['key'] ?? 'unverified');
    }

    public function label(): string
    {
        return (string) ($this->config['label'] ?? $this->key());
    }

    public function isConfigured(): bool
    {
        return false;
    }

    public function createCheckout(Order $order): CheckoutSession
    {
        throw new RuntimeException($this->reason());
    }

    public function parseWebhook(Request $request): PaymentEvent
    {
        throw new RuntimeException($this->reason());
    }

    public function refund(Payment $payment, int $amountMinor): void
    {
        throw new RuntimeException($this->reason());
    }

    private function reason(): string
    {
        return sprintf(
            'The %s driver is not implemented: %s',
            $this->label(),
            (string) ($this->config['reason'] ?? 'its API documentation could not be verified at build time.'),
        );
    }

    public function testConnection(): bool
    {
        return false;
    }
}
