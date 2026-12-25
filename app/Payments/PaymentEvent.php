<?php

namespace App\Payments;

final readonly class PaymentEvent
{
    public function __construct(
        public string $gateway,
        public string $eventId,
        public string $orderReference,
        public string $status,          // succeeded | failed
        public ?int $amountMinor,
        public ?string $paymentReference = null,
        public array $raw = [],
        // The currency the gateway says it charged in. Null when the payload
        // did not name one; the amount check then cannot compare currencies and
        // says so in its own message.
        public ?string $currency = null,
    ) {}

    public function succeeded(): bool
    {
        return $this->status === 'succeeded';
    }
}
