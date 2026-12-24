<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use App\Services\ReviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ReviewsTest extends TestCase
{
    use RefreshDatabase;

    private function bought(User $user, Product $product, OrderStatus $status = OrderStatus::Paid): Order
    {
        $order = Order::factory()->create([
            'user_id' => $user->id,
            'status' => $status,
            'currency' => Currency::EGP,
            'subtotal_minor' => 10000,
            'total_minor' => 10000,
        ]);

        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit_price_minor' => 10000,
            'quantity' => 1,
            'line_total_minor' => 10000,
        ]);

        return $order;
    }

    #[Test]
    public function a_customer_who_did_not_buy_cannot_review(): void
    {
        $product = Product::factory()->create();
        $stranger = User::factory()->create();

        $this->actingAs($stranger)
            ->post('/products/'.$product->id.'/reviews', ['rating' => 5, 'body' => 'حلو'])
            ->assertSessionHasErrors('rating');

        $this->assertSame(0, Review::query()->count());
    }

    #[Test]
    public function a_customer_who_bought_can_review_and_it_waits_for_approval(): void
    {
        $product = Product::factory()->create();
        $buyer = User::factory()->create();
        $this->bought($buyer, $product);

        $this->actingAs($buyer)
            ->post('/products/'.$product->id.'/reviews', ['rating' => 4, 'body' => 'وصل بسرعة'])
            ->assertRedirect();

        $review = Review::query()->sole();

        $this->assertSame(Review::STATUS_PENDING, $review->status);
        $this->assertSame(4, $review->rating);
    }

    #[Test]
    public function an_unpaid_order_does_not_earn_a_review(): void
    {
        $product = Product::factory()->create();
        $buyer = User::factory()->create();
        $this->bought($buyer, $product, OrderStatus::Pending);

        $this->actingAs($buyer)
            ->post('/products/'.$product->id.'/reviews', ['rating' => 5])
            ->assertSessionHasErrors('rating');
    }

    #[Test]
    public function the_same_customer_cannot_review_a_product_twice(): void
    {
        $product = Product::factory()->create();
        $buyer = User::factory()->create();
        $this->bought($buyer, $product);

        $service = app(ReviewService::class);
        $service->submit($buyer, $product, 5, null);

        $this->expectException(ValidationException::class);

        $service->submit($buyer, $product, 3, 'تاني');
    }

    #[Test]
    public function a_pending_review_does_not_show_on_the_product_page(): void
    {
        $product = Product::factory()->create(['is_active' => true]);
        $buyer = User::factory()->create(['name' => 'سامي']);
        $this->bought($buyer, $product);

        app(ReviewService::class)->submit($buyer, $product, 5, 'خدمة ممتازة');

        $this->get('/products/'.$product->id)
            ->assertOk()
            ->assertDontSee('خدمة ممتازة')
            ->assertSee('لسه مفيش تقييمات');
    }

    #[Test]
    public function an_approved_review_shows_with_the_average_and_the_count(): void
    {
        $product = Product::factory()->create(['is_active' => true]);
        $service = app(ReviewService::class);

        foreach ([5, 4, 3] as $index => $rating) {
            $buyer = User::factory()->create();
            $this->bought($buyer, $product);
            $service->approve($service->submit($buyer, $product, $rating, 'رأي رقم '.$index));
        }

        $this->get('/products/'.$product->id)
            ->assertOk()
            ->assertSee('4.0')
            ->assertSee('3 مراجعة')
            ->assertSee('رأي رقم 0');
    }

    #[Test]
    public function the_owner_approves_and_rejects_from_the_admin_queue(): void
    {
        $product = Product::factory()->create(['is_active' => true]);
        $buyer = User::factory()->create();
        $this->bought($buyer, $product);

        $review = app(ReviewService::class)->submit($buyer, $product, 5, 'تمام');
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get('/admin/reviews')->assertOk()->assertSee('تمام');

        $this->actingAs($admin)->post('/admin/reviews/'.$review->id.'/approve')->assertRedirect();
        $this->assertSame(Review::STATUS_APPROVED, $review->fresh()->status);

        $this->actingAs($admin)->post('/admin/reviews/'.$review->id.'/reject')->assertRedirect();
        $this->assertSame(Review::STATUS_REJECTED, $review->fresh()->status);
    }
}
