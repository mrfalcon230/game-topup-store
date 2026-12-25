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
     * @param  array<string, array<string, mixed>>  $savedCredentials
     */
    /**
     * @param  array<string, array<string, mixed>>  $gateways
     * @param  array<string, array<string, mixed>>  $savedCredentials
     * @param  array<int, string>  $readyKeys  gateways whose credentials passed the connection test
     */
    public function __construct(
        private readonly array $gateways,
        private readonly array $savedCredentials = [],
        private readonly array $readyKeys = [],
    ) {}

    public function driver(string $key): PaymentGateway
    {
        $config = $this->gateways[$key] ?? null;

        if ($config === null) {
            throw new InvalidArgumentException("Unknown payment gateway [{$key}].");
        }

        // Credentials saved from the admin panel win over the environment, so a
        // buyer of this store can configure gateways without touching .env.
        $saved = $this->savedCredentials[$key] ?? null;

        if (is_array($saved)) {
            $config = array_merge($config, $saved);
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

            if (! $gateway->isConfigured()) {
                continue;
            }

            // The demo gateway exists so a fresh install can take a payment
            // without an account, and it is only ever offered outside
            // production. In production it is not a gateway at all.
            if ($key === 'fakegateway') {
                if (app()->isProduction()) {
                    continue;
                }
            } elseif (! in_array($key, $this->readyKeys, true)) {
                // A gateway saved from the admin panel only goes live after its
                // credentials passed the connection test.
                continue;
            }

            $available[$key] = $gateway->label();
        }

        return $available;
    }
}
