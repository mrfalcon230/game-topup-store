<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Models\CurrencyRate;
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

/**
 * Products are priced in Egyptian pounds and sold in nine currencies, so the
 * rate the store charges with is refreshed daily, kept when the feed fails,
 * and carries the owner's margin.
 */
class AutoPricingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->seed(CurrencySeeder::class);
    }

    #[Test]
    public function the_fx_refresh_command_stores_the_live_rates_and_stamps_the_time(): void
    {
        Http::fake([
            'open.er-api.com/*' => Http::response([
                'result' => 'success',
                'base_code' => 'EGP',
                'rates' => ['EGP' => 1, 'USD' => 0.0195, 'SAR' => 0.0745, 'KWD' => 0.0060, 'AED' => 0.0715],
            ], 200),
        ]);

        $this->artisan('fx:refresh')->assertSuccessful();

        $usd = CurrencyRate::query()->where('code', 'USD')->sole();

        $this->assertSame('0.01950000', $usd->rate);
        $this->assertNotNull($usd->rates_updated_at);
    }

    #[Test]
    public function the_old_command_name_still_runs(): void
    {
        Http::fake([
            'open.er-api.com/*' => Http::response(['rates' => ['USD' => 0.02]], 200),
        ]);

        $this->artisan('currencies:refresh')->assertSuccessful();
    }

    #[Test]
    public function a_dead_feed_leaves_yesterdays_rate_in_place_instead_of_zeroing_it(): void
    {
        $before = CurrencyRate::query()->where('code', 'USD')->sole()->rate;

        Http::fake(['open.er-api.com/*' => Http::response('gateway down', 503)]);

        $this->artisan('fx:refresh')->assertFailed();

        $this->assertSame($before, CurrencyRate::query()->where('code', 'USD')->sole()->rate);
        $this->assertGreaterThan(0, app(CurrencyService::class)->rate(Currency::USD));
    }

    #[Test]
    public function a_percentage_margin_is_added_to_the_rate_the_customer_pays(): void
    {
        CurrencyRate::query()->where('code', 'USD')->update([
            'rate' => 0.02,
            'margin_type' => CurrencyRate::MARGIN_PERCENT,
            'margin_value' => 10,
        ]);

        app(CurrencyService::class)->forgetRates();

        // 100 EGP at 0.02 = 2.00 USD, plus a 10% margin = 2.20 USD.
        $converted = app(CurrencyService::class)->convert(Money::of(10000, Currency::EGP), Currency::USD);

        $this->assertSame(220, $converted->minor);
    }

    #[Test]
    public function a_flat_margin_is_added_in_the_currency_the_customer_sees(): void
    {
        CurrencyRate::query()->where('code', 'KWD')->update([
            'rate' => 0.006,
            'margin_type' => CurrencyRate::MARGIN_FIXED,
            'margin_value' => 0.5,
        ]);

        app(CurrencyService::class)->forgetRates();

        // 100 EGP at 0.006 = 0.600 KWD, plus a flat 0.500 KWD = 1.100 KWD.
        $converted = app(CurrencyService::class)->convert(Money::of(10000, Currency::EGP), Currency::KWD);

        $this->assertSame(1100, $converted->minor);
    }

    #[Test]
    public function the_admin_sets_the_margin_and_the_storefront_uses_it_at_once(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->put('/admin/currencies/USD', [
            'rate' => 0.02,
            'enabled' => '1',
            'margin_type' => CurrencyRate::MARGIN_PERCENT,
            'margin_value' => 25,
        ])->assertRedirect();

        $this->assertSame('percent', CurrencyRate::query()->where('code', 'USD')->sole()->margin_type);

        // No cache flush in the test: the controller has to retire the table.
        $this->actingAs(User::factory()->create())->post('/currency', ['code' => 'USD']);

        $product = Product::factory()->create(['price_minor' => 10000, 'currency' => Currency::EGP]);
        ProductCode::factory()->count(2)->create(['product_id' => $product->id]);

        // 100 EGP at 0.02 with a 25% margin = 2.50 USD.
        $this->get('/products/'.$product->id)->assertSee('2.50');
    }

    #[Test]
    public function a_shopper_in_another_currency_still_sees_the_pound_equivalent(): void
    {
        $product = Product::factory()->create(['price_minor' => 10000, 'currency' => Currency::EGP]);
        ProductCode::factory()->count(2)->create(['product_id' => $product->id]);

        $this->actingAs(User::factory()->create())->post('/currency', ['code' => 'USD']);

        $this->get('/products/'.$product->id)
            ->assertSee('≈', false)
            ->assertSee('100.00');
    }

    #[Test]
    public function the_pound_price_has_no_duplicate_equivalent_line(): void
    {
        $product = Product::factory()->create(['price_minor' => 10000, 'currency' => Currency::EGP]);
        ProductCode::factory()->count(2)->create(['product_id' => $product->id]);

        $this->get('/products/'.$product->id)
            ->assertDontSee('≈', false);
    }
}
