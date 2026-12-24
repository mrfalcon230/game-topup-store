<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCode;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\CurrencyService;
use App\Services\OrderService;
use App\Services\WalletService;
use App\Support\Money;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class WalletTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->seed(CurrencySeeder::class);
    }

    private function product(int $priceMinor = 10000): Product
    {
        $product = Product::factory()->create([
            'price_minor' => $priceMinor,
            'currency' => Currency::EGP,
            'is_active' => true,
        ]);
        ProductCode::factory()->count(5)->create(['product_id' => $product->id]);

        return $product;
    }

    private function wallet(): WalletService
    {
        return app(WalletService::class);
    }

    #[Test]
    public function a_deposit_raises_the_balance_and_writes_a_movement(): void
    {
        $user = User::factory()->create();

        $this->wallet()->deposit($user, Money::of(25000, Currency::EGP), 'رصيد ترحيبي');

        $this->assertSame(25000, $this->wallet()->balance($user)->minor);
        $this->assertDatabaseHas('wallet_transactions', [
            'user_id' => $user->id,
            'type' => WalletTransaction::TYPE_DEPOSIT,
            'amount_minor' => 25000,
            'balance_after_minor' => 25000,
        ]);
    }

    #[Test]
    public function the_balance_can_never_go_negative(): void
    {
        $user = User::factory()->create();
        $this->wallet()->deposit($user, Money::of(5000, Currency::EGP));

        $this->expectException(ValidationException::class);

        $this->wallet()->withdraw($user, Money::of(9000, Currency::EGP));
    }

    #[Test]
    public function spending_on_an_order_deducts_and_records_it(): void
    {
        $user = User::factory()->create();
        $product = $this->product(10000);
        $this->wallet()->deposit($user, Money::of(20000, Currency::EGP));

        $order = app(OrderService::class)->create($user, [['product_id' => $product->id, 'quantity' => 1]]);

        $covered = $this->wallet()->charge($user, $order, Money::of($order->total_minor, $order->currency));

        $this->assertSame(10000, $covered->minor);
        $this->assertSame(10000, $this->wallet()->balance($user)->minor);
        $this->assertDatabaseHas('wallet_transactions', [
            'order_id' => $order->id,
            'type' => WalletTransaction::TYPE_PURCHASE,
            'amount_minor' => -10000,
        ]);
    }

    #[Test]
    public function an_order_cannot_be_charged_twice(): void
    {
        $user = User::factory()->create();
        $product = $this->product(10000);
        $this->wallet()->deposit($user, Money::of(50000, Currency::EGP));

        $order = app(OrderService::class)->create($user, [['product_id' => $product->id, 'quantity' => 1]]);

        $this->wallet()->charge($user, $order, Money::of(10000, Currency::EGP));

        $this->expectException(ValidationException::class);

        $this->wallet()->charge($user, $order, Money::of(10000, Currency::EGP));
    }

    #[Test]
    public function a_wallet_with_no_money_cannot_be_used(): void
    {
        $user = User::factory()->create();
        $product = $this->product(10000);

        $order = app(OrderService::class)->create($user, [['product_id' => $product->id, 'quantity' => 1]]);

        $this->expectException(ValidationException::class);

        $this->wallet()->charge($user, $order, Money::of(10000, Currency::EGP));
    }

    #[Test]
    public function cancelling_an_order_returns_the_money_to_the_wallet(): void
    {
        $user = User::factory()->create();
        $product = $this->product(10000);
        $this->wallet()->deposit($user, Money::of(30000, Currency::EGP));

        $orders = app(OrderService::class);
        $order = $orders->create($user, [['product_id' => $product->id, 'quantity' => 1]]);
        $this->wallet()->charge($user, $order, Money::of(10000, Currency::EGP));

        $this->assertSame(20000, $this->wallet()->balance($user)->minor);

        $orders->cancel($order);

        $this->assertSame(30000, $this->wallet()->balance($user)->minor);
        $this->assertDatabaseHas('wallet_transactions', [
            'order_id' => $order->id,
            'type' => WalletTransaction::TYPE_REFUND,
            'amount_minor' => 10000,
        ]);
    }

    #[Test]
    public function a_refund_is_only_paid_once(): void
    {
        $user = User::factory()->create();
        $product = $this->product(10000);
        $this->wallet()->deposit($user, Money::of(20000, Currency::EGP));

        $order = app(OrderService::class)->create($user, [['product_id' => $product->id, 'quantity' => 1]]);
        $this->wallet()->charge($user, $order, Money::of(10000, Currency::EGP));

        $this->wallet()->refund($order);
        $this->wallet()->refund($order);

        $this->assertSame(20000, $this->wallet()->balance($user)->minor);
        $this->assertSame(1, WalletTransaction::query()->where('order_id', $order->id)->where('type', 'refund')->count());
    }

    #[Test]
    public function a_wallet_in_base_currency_covers_a_kwd_order_at_the_stored_rate(): void
    {
        $user = User::factory()->create();
        $product = $this->product(10000);
        $this->wallet()->deposit($user, Money::of(10000, Currency::EGP));

        app(CurrencyService::class)->setCurrent(Currency::KWD);

        $order = app(OrderService::class)->create($user, [['product_id' => $product->id, 'quantity' => 1]]);
        $this->assertSame(620, $order->total_minor);

        $covered = $this->wallet()->charge($user, $order, Money::of(620, Currency::KWD));

        $this->assertSame(Currency::KWD, $covered->currency);
        $this->assertSame(620, $covered->minor);
        $this->assertSame(0, $this->wallet()->balance($user)->minor);
    }

    #[Test]
    public function checkout_with_the_wallet_settles_the_order_without_a_gateway(): void
    {
        $user = User::factory()->create();
        $product = $this->product(10000);
        $this->wallet()->deposit($user, Money::of(50000, Currency::EGP));

        $this->actingAs($user)->post('/checkout', [
            'name' => 'محمود',
            'email' => $user->email,
            'gateway' => 'fakegateway',
            'use_wallet' => '1',
            'items' => json_encode([['product_id' => $product->id, 'quantity' => 1]]),
        ])->assertRedirect();

        $order = Order::query()->sole();

        $this->assertSame(10000, $order->wallet_paid_minor);
        $this->assertSame(0, $order->total_minor);
        // Paid without a gateway, then delivered by the queued job (sync in tests).
        $this->assertNotNull($order->paid_at);
        $this->assertContains($order->status, [OrderStatus::Paid, OrderStatus::Fulfilled]);
        $this->assertSame(40000, $this->wallet()->balance($user)->minor);
    }

    #[Test]
    public function a_partial_wallet_payment_leaves_the_rest_for_the_gateway(): void
    {
        $user = User::factory()->create();
        $product = $this->product(10000);
        $this->wallet()->deposit($user, Money::of(3000, Currency::EGP));

        $this->actingAs($user)->post('/checkout', [
            'name' => 'محمود',
            'email' => $user->email,
            'gateway' => 'fakegateway',
            'use_wallet' => '1',
            'items' => json_encode([['product_id' => $product->id, 'quantity' => 1]]),
        ])->assertRedirect();

        $order = Order::query()->sole();

        $this->assertSame(3000, $order->wallet_paid_minor);
        $this->assertSame(7000, $order->total_minor);
        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertSame(0, $this->wallet()->balance($user)->minor);
    }

    #[Test]
    public function every_movement_carries_the_balance_after_it(): void
    {
        $user = User::factory()->create();

        $this->wallet()->deposit($user, Money::of(10000, Currency::EGP));
        $this->wallet()->deposit($user, Money::of(5000, Currency::EGP));
        $this->wallet()->withdraw($user, Money::of(2000, Currency::EGP));

        $rows = WalletTransaction::query()->where('user_id', $user->id)->orderBy('id')->pluck('balance_after_minor')->all();

        $this->assertSame([10000, 15000, 13000], $rows);
    }
}
