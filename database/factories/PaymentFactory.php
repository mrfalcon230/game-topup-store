<?php

namespace Database\Factories;

use App\Enums\Currency;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'provider' => 'fakegateway',
            'provider_reference' => 'pay_'.Str::lower(Str::random(16)),
            'provider_event_id' => 'evt_'.Str::lower(Str::random(16)),
            'amount_minor' => 10000,
            'currency' => Currency::EGP,
            'status' => PaymentStatus::Pending,
            'payload' => [],
            'paid_at' => null,
        ];
    }

    public function succeeded(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentStatus::Succeeded,
            'paid_at' => now(),
        ]);
    }
}
