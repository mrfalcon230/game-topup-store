<?php

namespace Tests\Feature;

use App\Models\DiscountCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CouponAdminTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    #[Test]
    public function the_owner_creates_a_percentage_coupon(): void
    {
        $this->actingAs($this->admin())
            ->post('/admin/coupons', [
                'code' => 'eid25',
                'type' => 'percent',
                'value' => '25',
                'min_subtotal' => '150',
                'usage_limit' => '100',
                'per_customer_limit' => '1',
                'is_active' => '1',
            ])
            ->assertRedirect();

        $code = DiscountCode::query()->sole();

        $this->assertSame('EID25', $code->code);
        $this->assertSame(25, $code->value);
        $this->assertSame(15000, $code->min_subtotal_minor);
        $this->assertSame(100, $code->usage_limit);
        $this->assertTrue($code->is_active);
    }

    #[Test]
    public function a_fixed_coupon_stores_the_amount_in_minor_units(): void
    {
        $this->actingAs($this->admin())->post('/admin/coupons', [
            'code' => 'SAVE10',
            'type' => 'fixed',
            'value' => '10.50',
        ])->assertRedirect();

        $this->assertSame(1050, DiscountCode::query()->sole()->value);
    }

    #[Test]
    public function a_percentage_above_one_hundred_is_refused(): void
    {
        $this->actingAs($this->admin())->post('/admin/coupons', [
            'code' => 'TOOMUCH',
            'type' => 'percent',
            'value' => '150',
        ])->assertSessionHasErrors('value');

        $this->assertSame(0, DiscountCode::query()->count());
    }

    #[Test]
    public function the_owner_stops_a_coupon_and_it_stops_working(): void
    {
        $coupon = DiscountCode::query()->create([
            'code' => 'PAUSED',
            'type' => 'percent',
            'value' => 10,
            'per_customer_limit' => 1,
            'used_count' => 0,
            'is_active' => true,
        ]);

        $this->actingAs($this->admin())
            ->post('/admin/coupons/'.$coupon->id.'/toggle')
            ->assertRedirect();

        $this->assertFalse($coupon->fresh()->is_active);
    }

    #[Test]
    public function a_category_coupon_only_discounts_that_category(): void
    {
        $category = \App\Models\Category::query()->create(['name' => 'بطاقات بلايستيشن', 'slug' => 'ps']);
        $other = \App\Models\Category::query()->create(['name' => 'بطاقات ستيم', 'slug' => 'steam']);

        $inCategory = \App\Models\Product::factory()->create(['price_minor' => 10000, 'category_id' => $category->id]);
        $outside = \App\Models\Product::factory()->create(['price_minor' => 20000, 'category_id' => $other->id]);

        $coupon = DiscountCode::query()->create([
            'code' => 'PS20',
            'type' => 'percent',
            'scope' => DiscountCode::SCOPE_CATEGORY,
            'scope_id' => $category->id,
            'value' => 20,
            'per_customer_limit' => 1,
            'used_count' => 0,
            'is_active' => true,
        ]);

        $user = User::factory()->create();
        $subtotal = \App\Support\Money::of(30000, \App\Enums\Currency::EGP);

        $result = app(\App\Services\DiscountService::class)->resolve($coupon->code, $user, $subtotal, [
            ['product_id' => $inCategory->id, 'line_total' => \App\Support\Money::of(10000, \App\Enums\Currency::EGP)],
            ['product_id' => $outside->id, 'line_total' => \App\Support\Money::of(20000, \App\Enums\Currency::EGP)],
        ]);

        // 20% of the 100 EGP line only, not of the whole 300 EGP cart.
        $this->assertSame(2000, $result['amount']->minor);
    }

    #[Test]
    public function a_coupon_that_matches_nothing_in_the_cart_is_refused(): void
    {
        $coupon = DiscountCode::query()->create([
            'code' => 'ONLYONE',
            'type' => 'percent',
            'scope' => DiscountCode::SCOPE_PRODUCT,
            'scope_id' => 999,
            'value' => 10,
            'per_customer_limit' => 1,
            'used_count' => 0,
            'is_active' => true,
        ]);

        $product = \App\Models\Product::factory()->create(['price_minor' => 10000]);

        $this->expectException(\Illuminate\Validation\ValidationException::class);

        app(\App\Services\DiscountService::class)->resolve(
            $coupon->code,
            User::factory()->create(),
            \App\Support\Money::of(10000, \App\Enums\Currency::EGP),
            [['product_id' => $product->id, 'line_total' => \App\Support\Money::of(10000, \App\Enums\Currency::EGP)]],
        );
    }

    #[Test]
    public function the_same_code_cannot_be_created_twice(): void
    {
        $this->actingAs($this->admin())->post('/admin/coupons', [
            'code' => 'ONCE',
            'type' => 'percent',
            'value' => '10',
        ]);

        $this->actingAs($this->admin())->post('/admin/coupons', [
            'code' => 'ONCE',
            'type' => 'percent',
            'value' => '20',
        ])->assertSessionHasErrors('code');

        $this->assertSame(1, DiscountCode::query()->count());
    }
}
