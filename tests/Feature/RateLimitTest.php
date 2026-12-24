<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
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

    #[Test]
    public function registrations_are_throttled_per_ip(): void
    {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post('/register', [
                'name' => 'عميل '.$attempt,
                'email' => "signup{$attempt}@example.com",
                'password' => 'a-good-password',
                'password_confirmation' => 'a-good-password',
            ])->assertRedirect();

            // Signing up signs you in, and the form is closed to a signed-in
            // visitor, so each attempt starts as a stranger again.
            Auth::logout();
            $this->flushSession();
        }

        $this->assertSame(5, User::query()->count());

        // The sixth is refused before the form is even validated, and the
        // visitor is sent back to it with the reason in plain words.
        $this->post('/register', [
            'name' => 'عميل 6',
            'email' => 'signup6@example.com',
            'password' => 'a-good-password',
            'password_confirmation' => 'a-good-password',
        ])->assertRedirect()
            ->assertSessionHasErrors('email');

        $this->assertSame(5, User::query()->count());
        $this->assertDatabaseMissing('users', ['email' => 'signup6@example.com']);
    }
}
