<?php

namespace Database\Factories;

use App\Models\IdempotencyKey;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<IdempotencyKey>
 */
class IdempotencyKeyFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'key' => (string) Str::uuid(),
            'request_hash' => hash('sha256', '{}'),
            'response_code' => 201,
            'response_body' => '{}',
            'expires_at' => now()->addDay(),
        ];
    }
}
