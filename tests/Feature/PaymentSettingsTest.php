<?php

namespace Tests\Feature;

use App\Models\PaymentGatewaySetting;
use App\Models\Product;
use App\Models\ProductCode;
use App\Models\User;
use App\Payments\PaymentGatewayManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PaymentSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    #[Test]
    public function saved_keys_are_encrypted_at_rest(): void
    {
        $this->actingAs($this->admin())->put('/admin/payments/stripe', [
            'credentials' => ['secret_key' => 'sk_live_supersecret', 'webhook_secret' => 'whsec_123'],
            'enabled' => '1',
        ])->assertRedirect();

        $raw = \DB::table('payment_gateway_settings')->where('key', 'stripe')->value('credentials');

        $this->assertStringNotContainsString('sk_live_supersecret', (string) $raw);

        $setting = PaymentGatewaySetting::query()->where('key', 'stripe')->sole();
        $this->assertSame('sk_live_supersecret', $setting->credentials['secret_key']);
    }

    #[Test]
    public function the_panel_never_renders_a_stored_secret(): void
    {
        PaymentGatewaySetting::create([
            'key' => 'stripe',
            'enabled' => true,
            'credentials' => ['secret_key' => 'sk_live_supersecret', 'webhook_secret' => 'whsec_123'],
        ]);

        $response = $this->actingAs($this->admin())->get('/admin/payments');

        $response->assertOk();
        $this->assertStringNotContainsString('sk_live_supersecret', $response->getContent());
    }

    #[Test]
    public function a_gateway_is_hidden_until_its_connection_test_passes(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->put('/admin/payments/stripe', [
            'credentials' => ['secret_key' => 'sk_test_ok', 'webhook_secret' => 'whsec_ok'],
            'enabled' => '1',
        ]);

        // Saved but not tested: still not offered at checkout.
        $this->assertArrayNotHasKey('stripe', app(PaymentGatewayManager::class)->available());

        Http::fake(['https://api.stripe.com/*' => Http::response(['available' => []], 200)]);

        $this->actingAs($admin)->post('/admin/payments/stripe/test')->assertRedirect();

        $this->assertSame('ok', PaymentGatewaySetting::query()->where('key', 'stripe')->value('status'));
        $this->assertArrayHasKey('stripe', app(PaymentGatewayManager::class)->available());
    }

    #[Test]
    public function a_rejected_key_keeps_the_gateway_off_and_reports_the_failure(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->put('/admin/payments/stripe', [
            'credentials' => ['secret_key' => 'sk_wrong', 'webhook_secret' => 'whsec_wrong'],
            'enabled' => '1',
        ]);

        Http::fake(['https://api.stripe.com/*' => Http::response(['error' => 'invalid api key'], 401)]);

        $this->actingAs($admin)->post('/admin/payments/stripe/test')
            ->assertRedirect()
            ->assertSessionHas('error');

        $setting = PaymentGatewaySetting::query()->where('key', 'stripe')->sole();
        $this->assertSame('failed', $setting->status);
        $this->assertArrayNotHasKey('stripe', app(PaymentGatewayManager::class)->available());
    }

    #[Test]
    public function the_checkout_offers_only_ready_gateways_and_records_the_choice(): void
    {
        PaymentGatewaySetting::create([
            'key' => 'paymob',
            'enabled' => true,
            'status' => 'ok',
            'credentials' => ['api_key' => 'k', 'integration_id' => '1', 'iframe_id' => '2', 'hmac_secret' => 'h'],
        ]);

        $user = User::factory()->create();
        $this->actingAs($user);

        $this->get('/checkout')->assertOk()->assertSee('Paymob');

        $product = Product::factory()->pricedAt(5000)->create();
        ProductCode::factory()->create(['product_id' => $product->id]);

        $this->post('/checkout', [
            'name' => $user->name,
            'email' => $user->email,
            'items' => json_encode([['product_id' => $product->id, 'quantity' => 1]]),
            'gateway' => 'paymob',
        ])->assertRedirect();

        $this->assertDatabaseHas('payments', ['provider' => 'paymob', 'amount_minor' => 5000]);
    }

    #[Test]
    public function the_demo_gateway_works_with_no_keys_so_a_buyer_can_try_the_store(): void
    {
        $this->assertArrayHasKey('fakegateway', app(PaymentGatewayManager::class)->available());
    }

    #[Test]
    public function a_customer_cannot_open_the_payment_settings(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin/payments')->assertForbidden();
    }

    #[Test]
    public function a_guest_is_sent_to_login_before_the_payment_settings(): void
    {
        $this->get('/admin/payments')->assertRedirect('/login');
    }
}
