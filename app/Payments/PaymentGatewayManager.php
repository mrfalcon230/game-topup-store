<?php

namespace App\Payments;

use InvalidArgumentException;

/**
 * Resolves a gateway key to its driver. Only gateways with credentials in the
 * environment are reported as available, so the checkout never offers a method
 * that would fail on the next request.
 */
class PaymentGatewayManager
{
    /**
     * @param  array<string, array<string, mixed>>  $gateways
     */
    public function __construct(private readonly array $gateways) {}

    public function driver(string $key): PaymentGateway
    {
        $config = $this->gateways[$key] ?? null;

        if ($config === null) {
            throw new InvalidArgumentException("Unknown payment gateway [{$key}].");
        }

        $class = $config['driver'] ?? null;

        if (! is_string($class) || ! class_exists($class)) {
            throw new InvalidArgumentException("Payment gateway [{$key}] has no driver class.");
        }

        return new $class($config);
    }

    public function has(string $key): bool
    {
        return isset($this->gateways[$key]);
    }

    /**
     * @return array<string, string> key => label
     */
    public function available(): array
    {
        $available = [];

        foreach (array_keys($this->gateways) as $key) {
            $gateway = $this->driver($key);

            if ($gateway->isConfigured()) {
                $available[$key] = $gateway->label();
            }
        }

        return $available;
    }
}
