<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Jobs\DeliverResellerWebhook;
use App\Models\ApiKey;
use App\Models\Order;
use App\Models\Product;
use App\Models\ResellerWebhook;
use App\Models\User;
use App\Support\Totp;
use App\Support\WebhookUrlGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The six findings of the independent review, each with the test that keeps it
 * closed.
 */
class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        WebhookUrlGuard::resolveUsing(null);

        parent::tearDown();
    }

    // ---------------------------------------------------------------- S1

    private function customer(string $email = 'buyer@example.test'): User
    {
        return User::factory()->create([
            'email' => $email,
            'password' => Hash::make('secret-password'),
        ]);
    }

    #[Test]
    public function the_web_login_refuses_a_sixth_attempt(): void
    {
        $this->customer('admin@example.test');

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post('/login', ['email' => 'admin@example.test', 'password' => 'wrong-password'])
                ->assertRedirect()
                ->assertSessionHasErrors('email');
        }

        $this->post('/login', ['email' => 'admin@example.test', 'password' => 'wrong-password'])
            ->assertStatus(429);
    }

    #[Test]
    public function a_locked_web_login_refuses_even_the_right_password(): void
    {
        $this->customer('admin@example.test');

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post('/login', ['email' => 'admin@example.test', 'password' => 'wrong-password']);
        }

        $this->post('/login', ['email' => 'admin@example.test', 'password' => 'secret-password'])
            ->assertStatus(429);

        $this->assertGuest();
    }

    #[Test]
    public function a_successful_web_login_clears_the_counter(): void
    {
        $this->customer('admin@example.test');

        for ($attempt = 1; $attempt <= 4; $attempt++) {
            $this->post('/login', ['email' => 'admin@example.test', 'password' => 'wrong-password']);
        }

        $this->post('/login', ['email' => 'admin@example.test', 'password' => 'secret-password'])
            ->assertRedirect();

        $this->post('/logout');

        // The five allowed tries start again: four failures are still just
        // failures, and only the sixth is refused.
        for ($attempt = 1; $attempt <= 4; $attempt++) {
            $this->post('/login', ['email' => 'admin@example.test', 'password' => 'wrong-password'])
                ->assertRedirect();
        }

        $this->post('/login', ['email' => 'admin@example.test', 'password' => 'wrong-password'])
            ->assertRedirect();

        $this->post('/login', ['email' => 'admin@example.test', 'password' => 'wrong-password'])
            ->assertStatus(429);
    }

    #[Test]
    public function the_login_limit_is_per_address_and_email_not_global(): void
    {
        $this->customer('one@example.test');
        $this->customer('two@example.test');

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post('/login', ['email' => 'one@example.test', 'password' => 'wrong-password']);
        }

        $this->post('/login', ['email' => 'one@example.test', 'password' => 'wrong-password'])
            ->assertStatus(429);

        // A different account from the same address is untouched by that lock.
        $this->post('/login', ['email' => 'two@example.test', 'password' => 'secret-password'])
            ->assertRedirect();
    }

    // ---------------------------------------------------------------- S2

    /** @return array{0: User, 1: string} */
    private function adminWithTwoFactor(): array
    {
        $secret = Totp::generateSecret();

        $admin = User::factory()->admin()->create([
            'email' => 'owner@example.test',
            'password' => Hash::make('secret-password'),
        ]);

        $admin->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => ['AAAA1111'],
        ])->save();

        return [$admin->refresh(), $secret];
    }

    #[Test]
    public function the_second_factor_refuses_a_sixth_code(): void
    {
        [, $secret] = $this->adminWithTwoFactor();

        $this->post('/login', ['email' => 'owner@example.test', 'password' => 'secret-password'])
            ->assertRedirect(route('two-factor.challenge'));

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post('/two-factor/challenge', ['code' => '000000'])
                ->assertSessionHasErrors('code');
        }

        $this->post('/two-factor/challenge', ['code' => '000000'])->assertStatus(429);

        // The right code is refused as well while the step is locked.
        $this->post('/two-factor/challenge', ['code' => Totp::code($secret)])->assertStatus(429);

        $this->assertGuest();
    }

    #[Test]
    public function a_correct_code_still_signs_in_before_the_limit(): void
    {
        [, $secret] = $this->adminWithTwoFactor();

        $this->post('/login', ['email' => 'owner@example.test', 'password' => 'secret-password'])
            ->assertRedirect(route('two-factor.challenge'));

        $this->post('/two-factor/challenge', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post('/two-factor/challenge', ['code' => Totp::code($secret)])->assertRedirect();

        $this->assertAuthenticated();
    }

    // ---------------------------------------------------------------- S3

    private function resellerKey(): string
    {
        return ApiKey::issue(User::factory()->create(), 'شريك', ['catalog:read', 'webhooks:manage'])[1];
    }

    #[Test]
    public function a_webhook_cannot_point_at_the_servers_own_network(): void
    {
        $key = $this->resellerKey();

        $refused = [
            'http://partner.example/hook',
            'https://127.0.0.1/hook',
            'https://10.1.2.3/hook',
            'https://172.16.0.9/hook',
            'https://192.168.1.10/hook',
            'https://169.254.169.254/latest/meta-data/',
            'https://[::1]/hook',
            'https://user:pass@partner.example/hook',
        ];

        foreach ($refused as $url) {
            $this->withHeader('X-Api-Key', $key)
                ->postJson('/api/v1/reseller/webhooks', ['url' => $url, 'events' => ['price.updated']])
                ->assertStatus(422)
                ->assertJsonValidationErrors('url');
        }

        $this->assertSame(0, ResellerWebhook::query()->count());
    }

    #[Test]
    public function a_public_https_endpoint_is_still_accepted(): void
    {
        $this->withHeader('X-Api-Key', $this->resellerKey())
            ->postJson('/api/v1/reseller/webhooks', [
                'url' => 'https://partner.example/hooks/topup',
                'events' => ['price.updated'],
            ])
            ->assertCreated();
    }

    #[Test]
    public function a_name_that_resolves_inward_is_refused_at_send_time(): void
    {
        Http::fake();

        WebhookUrlGuard::resolveUsing(fn (string $host): array => ['10.0.0.7']);

        $hook = ResellerWebhook::query()->create([
            'user_id' => User::factory()->create()->id,
            'url' => 'https://partner.example/hooks/topup',
            'events' => ['price.updated'],
            'secret' => 's',
            'active' => true,
        ]);

        $delivery = $hook->deliveries()->create(['event' => 'price.updated', 'payload' => ['a' => 1]]);

        (new DeliverResellerWebhook($delivery))->handle();

        Http::assertNothingSent();

        $delivery->refresh();
        $this->assertNotNull($delivery->last_error);
        $this->assertNull($delivery->delivered_at);
    }

    #[Test]
    public function a_literal_internal_address_is_never_called_even_if_it_is_in_the_database(): void
    {
        Http::fake();

        $hook = ResellerWebhook::query()->create([
            'user_id' => User::factory()->create()->id,
            'url' => 'https://127.0.0.1:9000/admin',
            'events' => ['price.updated'],
            'secret' => 's',
            'active' => true,
        ]);

        $delivery = $hook->deliveries()->create(['event' => 'price.updated', 'payload' => ['a' => 1]]);

        (new DeliverResellerWebhook($delivery))->handle();

        Http::assertNothingSent();
        $this->assertNotNull($delivery->refresh()->last_error);
    }

    #[Test]
    public function a_redirect_from_the_endpoint_is_not_followed(): void
    {
        Http::fake(['partner.example/*' => Http::response('', 302, ['Location' => 'https://169.254.169.254/'])]);

        WebhookUrlGuard::resolveUsing(fn (string $host): array => ['93.184.216.34']);

        $hook = ResellerWebhook::query()->create([
            'user_id' => User::factory()->create()->id,
            'url' => 'https://partner.example/hooks/topup',
            'events' => ['price.updated'],
            'secret' => 's',
            'active' => true,
        ]);

        $delivery = $hook->deliveries()->create(['event' => 'price.updated', 'payload' => ['a' => 1]]);

        (new DeliverResellerWebhook($delivery))->handle();

        $delivery->refresh();
        $this->assertSame(302, $delivery->status_code);
        $this->assertStringContainsString('redirect', (string) $delivery->last_error);
        $this->assertNull($delivery->delivered_at);
    }

    // ---------------------------------------------------------------- S4

    #[Test]
    public function a_broken_per_page_is_a_validation_error_not_a_crash(): void
    {
        Product::factory()->create();
        Sanctum::actingAs(User::factory()->create());

        foreach (['abc', '-5', '0', '9999', '1.5'] as $value) {
            $this->getJson('/api/v1/products?per_page='.$value)
                ->assertStatus(422)
                ->assertJsonValidationErrors('per_page');

            $this->getJson('/api/v1/orders?per_page='.$value)
                ->assertStatus(422)
                ->assertJsonValidationErrors('per_page');
        }
    }

    #[Test]
    public function a_broken_per_page_is_refused_on_the_partner_api_too(): void
    {
        $key = ApiKey::issue(User::factory()->create(), 'شريك', ['catalog:read', 'orders:read'])[1];

        $this->withHeader('X-Api-Key', $key)
            ->getJson('/api/v1/catalog/products?per_page=-1')
            ->assertStatus(422)
            ->assertJsonValidationErrors('per_page');

        $this->withHeader('X-Api-Key', $key)
            ->getJson('/api/v1/reseller/transactions?per_page=abc')
            ->assertStatus(422)
            ->assertJsonValidationErrors('per_page');
    }

    #[Test]
    public function a_negative_quantity_in_the_web_cart_is_refused_before_stock(): void
    {
        $product = Product::factory()->create(['price_minor' => 10000, 'currency' => Currency::EGP]);
        $user = User::factory()->create();

        $this->actingAs($user)->post('/checkout', [
            'name' => 'محمود',
            'email' => 'buyer@example.test',
            'items' => json_encode([['product_id' => $product->id, 'quantity' => -3]]),
            'gateway' => 'fakegateway',
        ])->assertSessionHasErrors();

        $this->assertSame(0, Order::query()->count());
    }

    #[Test]
    public function a_negative_quantity_on_the_api_is_a_validation_error(): void
    {
        $product = Product::factory()->create();
        Sanctum::actingAs(User::factory()->create());

        $this->withHeader('Idempotency-Key', 'review-1')
            ->postJson('/api/v1/orders', [
                'items' => [['product_id' => $product->id, 'quantity' => -1]],
            ])->assertStatus(422)->assertJsonValidationErrors('items.0.quantity');
    }

    // ---------------------------------------------------------------- S5

    #[Test]
    public function the_csp_forbids_inline_scripts_and_frames(): void
    {
        $csp = $this->get('/')->headers->get('Content-Security-Policy');

        $this->assertNotNull($csp);
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $csp);
        $this->assertStringNotContainsString('*', $csp);
    }

    // ---------------------------------------------------------------- S6

    #[Test]
    public function a_report_window_must_be_a_date_and_must_be_bounded(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->getJson('/api/v1/admin/reports/sales?from=not-a-date')
            ->assertStatus(422)
            ->assertJsonValidationErrors('from');

        $this->actingAs($admin)
            ->getJson('/api/v1/admin/reports/sales?from=2026-05-01&to=2026-04-01')
            ->assertStatus(422)
            ->assertJsonValidationErrors('from');

        $this->actingAs($admin)
            ->getJson('/api/v1/admin/reports/sales?from=2020-01-01&to=2026-01-01')
            ->assertStatus(422)
            ->assertJsonValidationErrors('to');
    }

    #[Test]
    public function a_normal_report_window_still_answers(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->getJson('/api/v1/admin/reports/sales?from=2026-01-01&to=2026-01-31')
            ->assertOk()
            ->assertJsonPath('from', '2026-01-01');
    }
}
