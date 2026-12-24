<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RateLimitTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function login_attempts_are_throttled_per_ip(): void
    {
        User::factory()->create(['email' => 'rate@example.com', 'password' => 'secret-password']);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => 'rate@example.com',
                'password' => 'wrong-password',
            ])->assertStatus(422);
        }

        $this->postJson('/api/v1/auth/login', [
            'email' => 'rate@example.com',
            'password' => 'wrong-password',
        ])->assertStatus(429);
    }

    #[Test]
    public function the_api_allowance_is_per_authenticated_user(): void
    {
        Sanctum::actingAs(User::factory()->create());

        for ($request = 1; $request <= 60; $request++) {
            $this->getJson('/api/v1/orders')->assertOk();
        }

        $this->getJson('/api/v1/orders')->assertStatus(429);

        // A second user still has their own, untouched allowance.
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/orders')->assertOk();
    }
}
