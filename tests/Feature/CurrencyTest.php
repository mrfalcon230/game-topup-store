<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Http\Resources\OrderResource;
use App\Models\CurrencyRate;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCode;
use App\Models\User;
use App\Services\CurrencyService;
use App\Support\Money;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CurrencyTest extends TestCase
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
        $product = Product::factory()->create(['price_minor' => $priceMinor, 'currency' => Currency::EGP]);
        ProductCode::factory()->count(3)->create(['product_id' => $product->id]);

        return $product;
    }

    #[Test]
    public function the_base_currency_is_the_one_marked_base(): void
    {
        $this->assertSame(Currency::EGP, app(CurrencyService::class)->base());
        $this->assertSame(Currency::EGP, app(CurrencyService::class)->current());
    }

    #[Test]
    public function a_three_decimal_currency_keeps_its_third_decimal(): void
    {
        $service = app(CurrencyService::class);
        $service->setCurrent(Currency::KWD);

        // 100.00 EGP at 0.0062 KWD per pound is 0.62 KWD, which is 620 fils.
        $converted = $service->convert(Money::of(10000, Currency::EGP));

        $this->assertSame(Currency::KWD, $converted->currency);
        $this->assertSame(620, $converted->minor);
        $this->assertSame('0.620', number_format($converted->minor / 1000, 3, '.', ''));
    }

    #[Test]
    public function picking_a_currency_changes_the_price_on_the_storefront(): void
    {
        $this->product();

        $this->get('/')->assertSee('100.00');

        $this->post('/currency', ['code' => 'KWD'])->assertRedirect();

        $this->get('/')
            ->assertSee('0.620')
            ->assertSee('د.ك', false);

        $this->post('/currency', ['code' => 'SAR'])->assertRedirect();

        // 100 EGP * 0.0757 = 7.57 SAR
        $this->get('/')->assertSee('7.57');
    }

    #[Test]
    public function a_disabled_currency_cannot_be_picked(): void
    {
        CurrencyRate::query()->where('code', 'EUR')->update(['enabled' => false]);

        $this->post('/currency', ['code' => 'EUR'])
            ->assertSessionHasErrors('currency');

        $this->assertSame(Currency::EGP, app(CurrencyService::class)->current());
    }

    #[Test]
    public function checkout_stores_the_currency_and_the_rate_the_customer_saw(): void
    {
        $customer = User::factory()->create();
        $product = $this->product(10000);

        $this->actingAs($customer)
            ->post('/currency', ['code' => 'KWD'])
            ->assertRedirect();

        $this->actingAs($customer)->post('/checkout', [
            'name' => 'محمود',
            'email' => $customer->email,
            'gateway' => 'fakegateway',
            'items' => json_encode([['product_id' => $product->id, 'quantity' => 2]]),
        ])->assertRedirect();

        $order = Order::query()->sole();

        $this->assertSame(Currency::KWD, $order->currency);
        $this->assertEquals(0.0062, (float) $order->exchange_rate);
        $this->assertSame(1240, $order->total_minor);
        $this->assertSame(620, $order->items()->sole()->unit_price_minor);
    }

    #[Test]
    public function the_api_reports_the_rate_that_was_charged(): void
    {
        $order = Order::factory()->create([
            'currency' => Currency::KWD,
            'exchange_rate' => 0.0062,
            'subtotal_minor' => 620,
            'total_minor' => 620,
        ]);

        $json = (new OrderResource($order))->resolve();

        $this->assertSame('KWD', $json['currency']);
        $this->assertEquals(0.0062, $json['exchange_rate']);
    }

    #[Test]
    public function the_seller_can_change_a_rate_from_the_panel(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->put('/admin/currencies/SAR', [
            'rate' => '0.08',
            'enabled' => '1',
        ])->assertRedirect();

        $this->assertSame('0.08000000', CurrencyRate::query()->where('code', 'SAR')->sole()->rate);

        Cache::flush();
        $this->actingAs($admin)->post('/currency', ['code' => 'SAR']);

        $this->product();
        $this->get('/')->assertSee('8.00');
    }

    #[Test]
    public function the_refresh_command_stores_live_rates(): void
    {
        Http::fake([
            'open.er-api.com/*' => Http::response([
                'result' => 'success',
                'base_code' => 'EGP',
                'rates' => ['EGP' => 1, 'USD' => 0.02, 'SAR' => 0.075, 'KWD' => 0.0061, 'AED' => 0.0735],
            ], 200),
        ]);

        $this->artisan('currencies:refresh')->assertSuccessful();

        $this->assertSame('0.02000000', CurrencyRate::query()->where('code', 'USD')->sole()->rate);
        $this->assertNotNull(CurrencyRate::query()->where('code', 'USD')->sole()->rates_updated_at);
    }

    #[Test]
    public function a_failed_refresh_leaves_the_stored_rates_alone(): void
    {
        $before = CurrencyRate::query()->where('code', 'USD')->sole()->rate;

        Http::fake(['open.er-api.com/*' => Http::response('nope', 500)]);

        $this->artisan('currencies:refresh')->assertFailed();

        $this->assertSame($before, CurrencyRate::query()->where('code', 'USD')->sole()->rate);
    }

    #[Test]
    public function the_currency_switcher_only_lists_enabled_currencies(): void
    {
        CurrencyRate::query()->where('code', 'EUR')->update(['enabled' => false]);

        $this->get('/')
            ->assertSee('KWD', false)
            ->assertDontSee('EUR ·', false);
    }
}
