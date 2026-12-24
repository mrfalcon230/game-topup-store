<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Models\ApiKey;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCode;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\OrderService;
use App\Services\WalletService;
use App\Support\Money;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ResellerAccountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->seed(CurrencySeeder::class);
    }

    /**
     * @param  array<int, string>  $scopes
     * @return array{0: User, 1: ApiKey, 2: string}
     */
    private function reseller(int $balanceMinor = 0, array $scopes = ['catalog:read', 'orders:write', 'orders:read', 'keys:manage']): array
    {
        $user = User::factory()->create();
        [$key, $plain] = ApiKey::issue($user, 'شريك', $scopes);

        if ($balanceMinor > 0) {
            app(WalletService::class)->deposit($user, Money::of($balanceMinor, Currency::EGP));
        }

        return [$user, $key, $plain];
    }

    private function product(int $priceMinor = 10000, int $stock = 5): Product
    {
        $product = Product::factory()->create([
            'price_minor' => $priceMinor,
            'currency' => Currency::EGP,
            'is_active' => true,
        ]);
        ProductCode::factory()->count($stock)->create(['product_id' => $product->id]);

        return $product;
    }

    #[Test]
    public function an_order_is_paid_from_the_balance(): void
    {
        [$user, , $plain] = $this->reseller(50000);
        $product = $this->product(10000);

        $response = $this->withHeader('X-Api-Key', $plain)
            ->withHeader('Idempotency-Key', 'order-1')
            ->postJson('/api/v1/reseller/orders', ['items' => [['product_id' => $product->id, 'quantity' => 2]]])
            ->assertCreated();

        $this->assertSame(30000, $response->json('balance.available_minor'));

        $order = Order::query()->sole();
        $this->assertSame($user->id, $order->user_id);
        $this->assertSame(20000, $order->wallet_paid_minor);
        $this->assertNotNull($order->paid_at);
        $this->assertSame(30000, app(WalletService::class)->balance($user)->minor);
    }

    #[Test]
    public function an_order_without_enough_balance_is_refused_and_changes_nothing(): void
    {
        [$user, , $plain] = $this->reseller(5000);
        $product = $this->product(10000);

        $this->withHeader('X-Api-Key', $plain)
            ->withHeader('Idempotency-Key', 'order-2')
            ->postJson('/api/v1/reseller/orders', ['items' => [['product_id' => $product->id, 'quantity' => 1]]])
            ->assertStatus(402)
            ->assertJsonPath('code', 'insufficient_balance')
            ->assertJsonPath('available_minor', 5000);

        $this->assertSame(0, Order::query()->count());
        $this->assertSame(5000, app(WalletService::class)->balance($user)->minor);
        $this->assertSame(0, ProductCode::query()->where('status', 'reserved')->count());
    }

    #[Test]
    public function two_orders_racing_for_one_balance_only_one_wins(): void
    {
        [$user, , $plain] = $this->reseller(10000);
        $product = $this->product(10000, 5);

        $first = $this->withHeader('X-Api-Key', $plain)
            ->withHeader('Idempotency-Key', 'race-a')
            ->postJson('/api/v1/reseller/orders', ['items' => [['product_id' => $product->id, 'quantity' => 1]]]);

        $second = $this->withHeader('X-Api-Key', $plain)
            ->withHeader('Idempotency-Key', 'race-b')
            ->postJson('/api/v1/reseller/orders', ['items' => [['product_id' => $product->id, 'quantity' => 1]]]);

        $this->assertSame(201, $first->status());
        $this->assertSame(402, $second->status());
        $this->assertSame(1, Order::query()->count());
        $this->assertSame(0, app(WalletService::class)->balance($user)->minor);
    }

    #[Test]
    public function retrying_with_the_same_idempotency_key_charges_once(): void
    {
        [$user, , $plain] = $this->reseller(50000);
        $product = $this->product(10000);

        $payload = ['items' => [['product_id' => $product->id, 'quantity' => 1]]];

        $this->withHeader('X-Api-Key', $plain)->withHeader('Idempotency-Key', 'same-key')
            ->postJson('/api/v1/reseller/orders', $payload)->assertCreated();

        $this->withHeader('X-Api-Key', $plain)->withHeader('Idempotency-Key', 'same-key')
            ->postJson('/api/v1/reseller/orders', $payload)->assertCreated();

        $this->assertSame(1, Order::query()->count());
        $this->assertSame(40000, app(WalletService::class)->balance($user)->minor);
        $this->assertSame(1, WalletTransaction::query()->where('type', 'purchase')->count());
    }

    #[Test]
    public function cancelling_a_reseller_order_returns_the_money(): void
    {
        [$user] = $this->reseller(20000);
        $product = $this->product(10000);

        // A paid-but-not-yet-delivered order is the case that can be cancelled.
        $order = app(OrderService::class)->create($user, [['product_id' => $product->id, 'quantity' => 1]]);
        app(WalletService::class)->charge($user, $order, Money::of($order->total_minor, $order->currency));

        $this->assertSame(10000, app(WalletService::class)->balance($user)->minor);

        app(OrderService::class)->cancel($order);

        $this->assertSame(20000, app(WalletService::class)->balance($user)->minor);
        $this->assertDatabaseHas('wallet_transactions', ['order_id' => $order->id, 'type' => 'refund']);
    }

    #[Test]
    public function the_balance_endpoint_separates_available_and_in_flight(): void
    {
        [$user, , $plain] = $this->reseller(50000);
        $product = $this->product(10000);

        app(OrderService::class)->create($user, [['product_id' => $product->id, 'quantity' => 1]]);

        $response = $this->withHeader('X-Api-Key', $plain)->getJson('/api/v1/reseller/balance')->assertOk();

        $this->assertSame(50000, $response->json('data.available_minor'));
        $this->assertSame(10000, $response->json('data.reserved_minor'));
        $this->assertSame('EGP', $response->json('data.currency'));
    }

    #[Test]
    public function a_reseller_sees_only_its_own_transactions(): void
    {
        [$user, , $plain] = $this->reseller(10000);
        [$other] = $this->reseller(90000);

        app(WalletService::class)->deposit($other, Money::of(1000, Currency::EGP), 'إيداع تاني');

        $response = $this->withHeader('X-Api-Key', $plain)->getJson('/api/v1/reseller/transactions')->assertOk();

        foreach ($response->json('data') as $row) {
            $this->assertSame($user->id, $row['user_id']);
        }
    }

    #[Test]
    public function a_reseller_cannot_read_another_resellers_order(): void
    {
        [, , $ownerPlain] = $this->reseller(50000);
        $product = $this->product();

        $this->withHeader('X-Api-Key', $ownerPlain)->withHeader('Idempotency-Key', 'own-1')
            ->postJson('/api/v1/reseller/orders', ['items' => [['product_id' => $product->id, 'quantity' => 1]]])
            ->assertCreated();

        $order = Order::query()->sole();

        $this->app['auth']->forgetGuards();
        [, , $plain] = $this->reseller(50000);

        $this->withHeader('X-Api-Key', $plain)
            ->getJson('/api/v1/reseller/orders/'.$order->id)
            ->assertForbidden();
    }

    #[Test]
    public function a_reseller_lists_and_rotates_its_own_keys(): void
    {
        [, $key, $plain] = $this->reseller();

        $list = $this->withHeader('X-Api-Key', $plain)->getJson('/api/v1/reseller/keys')->assertOk();
        $this->assertSame(1, $list->json('meta.active'));
        $this->assertSame($key->id, $list->json('data.0.id'));
        $this->assertStringEndsWith('…', (string) $list->json('data.0.prefix'));

        $rotated = $this->withHeader('X-Api-Key', $plain)
            ->postJson('/api/v1/reseller/keys/'.$key->id.'/rotate')
            ->assertOk();

        $newPlain = $rotated->json('plain_key');
        $this->assertNotEmpty($newPlain);
        $this->assertSame($key->id, $rotated->json('revoked_id'));

        $this->app['auth']->forgetGuards();
        $this->withHeader('X-Api-Key', $plain)->getJson('/api/v1/reseller/keys')->assertStatus(401);

        $this->app['auth']->forgetGuards();
        $this->withHeader('X-Api-Key', $newPlain)->getJson('/api/v1/reseller/keys')->assertOk();
    }

    #[Test]
    public function a_reseller_can_create_keys_up_to_the_cap(): void
    {
        [$owner, , $plain] = $this->reseller();

        for ($i = 2; $i <= ApiKey::MAX_ACTIVE_PER_USER; $i++) {
            $this->withHeader('X-Api-Key', $plain)
                ->postJson('/api/v1/reseller/keys', ['name' => 'مفتاح '.$i, 'scopes' => ['catalog:read']])
                ->assertCreated();
        }

        $this->withHeader('X-Api-Key', $plain)
            ->postJson('/api/v1/reseller/keys', ['name' => 'زيادة', 'scopes' => ['catalog:read']])
            ->assertStatus(422);

        $this->assertSame(ApiKey::MAX_ACTIVE_PER_USER, ApiKey::activeCountFor($owner));
    }

    #[Test]
    public function a_reseller_cannot_create_a_key_more_powerful_than_its_own(): void
    {
        [, , $plain] = $this->reseller(0, ['catalog:read', 'keys:manage']);

        $this->withHeader('X-Api-Key', $plain)
            ->postJson('/api/v1/reseller/keys', ['name' => 'مفتاح', 'scopes' => ['orders:write']])
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_escalation');
    }

    #[Test]
    public function a_reseller_cannot_revoke_someone_elses_key(): void
    {
        [, $otherKey] = $this->reseller();
        [, , $plain] = $this->reseller();

        $this->withHeader('X-Api-Key', $plain)
            ->deleteJson('/api/v1/reseller/keys/'.$otherKey->id)
            ->assertNotFound();

        $this->assertFalse($otherKey->refresh()->isRevoked());
    }

    #[Test]
    public function the_last_used_ip_is_recorded_for_the_reseller_to_see(): void
    {
        [, $key, $plain] = $this->reseller();

        $this->withHeader('X-Api-Key', $plain)->getJson('/api/v1/catalog/products')->assertOk();

        $key->refresh();
        $this->assertNotNull($key->last_used_at);
        $this->assertNotNull($key->last_used_ip);
    }
}
