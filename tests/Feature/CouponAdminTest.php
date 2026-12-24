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
