<?php

namespace App\Payments;

final readonly class CheckoutSession
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public string $reference,
        public ?string $redirectUrl = null,
        public array $payload = [],
    ) {}
}
