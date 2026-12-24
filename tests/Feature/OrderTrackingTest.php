<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class OrderTrackingTest extends TestCase
{
    use RefreshDatabase;

    private function orderFor(User $user, OrderStatus $status = OrderStatus::Paid, ?string $phone = null): Order
    {
        return Order::factory()->create([
            'user_id' => $user->id,
            'status' => $status,
            'currency' => Currency::EGP,
            'subtotal_minor' => 10000,
            'total_minor' => 10000,
            'contact_phone' => $phone,
        ]);
    }

    #[Test]
    public function a_customer_finds_the_order_with_the_number_and_email(): void
    {
        $user = User::factory()->create(['email' => 'buyer@example.com']);
        $order = $this->orderFor($user, OrderStatus::Pending);
        $order->update(['status' => OrderStatus::Paid]);
        $order->update(['status' => OrderStatus::Fulfilled]);

        $this->post('/track', ['reference' => $order->reference, 'contact' => 'buyer@example.com'])
            ->assertOk()
            ->assertSee($order->reference)
            ->assertSee('اتسلم')
            ->assertSee('اتستلم');
    }

    #[Test]
    public function the_phone_on_the_order_works_too(): void
    {
        $user = User::factory()->create(['email' => 'buyer@example.com']);
        $order = $this->orderFor($user, OrderStatus::Paid, '01012345678');

        $this->post('/track', ['reference' => $order->reference, 'contact' => '01012345678'])
            ->assertOk()
            ->assertSee($order->reference);
    }

    #[Test]
    public function a_wrong_email_gets_a_generic_message_and_no_details(): void
    {
        $user = User::factory()->create(['email' => 'buyer@example.com', 'name' => 'سامي']);
        $order = $this->orderFor($user);

        $this->post('/track', ['reference' => $order->reference, 'contact' => 'someone-else@example.com'])
            ->assertOk()
            ->assertSee('مفيش أوردر بالبيانات دي')
            ->assertDontSee('سامي')
            ->assertDontSee('100.00');
    }

    #[Test]
    public function an_unknown_order_number_looks_exactly_like_a_wrong_email(): void
    {
        $user = User::factory()->create(['email' => 'buyer@example.com']);
        $this->orderFor($user);

        $this->post('/track', ['reference' => 'ORD-NOTHERE', 'contact' => 'buyer@example.com'])
            ->assertOk()
            ->assertSee('مفيش أوردر بالبيانات دي');
    }

    #[Test]
    public function every_status_change_is_stamped_on_the_timeline(): void
    {
        $user = User::factory()->create();
        $order = $this->orderFor($user, OrderStatus::Pending);

        $order->update(['status' => OrderStatus::Paid]);
        $order->update(['status' => OrderStatus::Fulfilled]);

        $this->assertSame(
            [OrderStatus::Pending, OrderStatus::Paid, OrderStatus::Fulfilled],
            $order->statusEvents()->get()->pluck('status')->all(),
        );
    }

    #[Test]
    public function the_track_page_opens_without_signing_in(): void
    {
        $this->get('/track')->assertOk()->assertSee('تتبع طلبك');
    }
}
