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
    ) {}

    public function succeeded(): bool
    {
        return $this->status === 'succeeded';
    }
}
