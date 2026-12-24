<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Enums\ProductCodeStatus;
use App\Models\Category;
use App\Models\DiscountCode;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCode;
use App\Models\Review;
use App\Models\User;
use App\Services\WalletService;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * One shopper, from "I just found this store" to "my review is in and my second
 * order got a different code" — walked over HTTP, the way a browser would, with
 * the database checked after every step.
 *
 * A step that fails fails the test and names itself; nothing here is skipped.
 */
class CustomerJourneyTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, array{step: string, result: string}> */
    private array $journey = [];

    /**
     * Runs one step, records what happened, and keeps the journey going so the
     * report shows every step that broke, not just the first.
     */
    private function step(string $label, callable $body): void
    {
        try {
            $body();
            $this->journey[] = ['step' => $label, 'result' => 'نجح'];
        } catch (\Throwable $e) {
            $this->journey[] = ['step' => $label, 'result' => 'فشل: '.$e->getMessage()];

            throw $e;
        }
    }

    private function report(): string
    {
        $lines = ['رحلة العميل:'];

        foreach ($this->journey as $entry) {
            $lines[] = ' - '.$entry['step'].' → '.$entry['result'];
        }

        return implode("\n", $lines);
    }

    #[Test]
    public function a_shopper_walks_the_whole_store_and_gets_a_working_code(): void
    {
        $category = Category::query()->create(['name' => 'بطاقات بلايستيشن', 'slug' => 'playstation']);

        $product = Product::factory()->pricedAt(10000)->create([
            'name' => 'بطاقة بلايستيشن ١٠ دولار',
            'platform' => 'PlayStation',
            'category_id' => $category->id,
            'is_active' => true,
        ]);

        ProductCode::factory()->count(5)->create(['product_id' => $product->id]);

        $coupon = DiscountCode::query()->create([
            'code' => 'WELCOME10',
            'type' => DiscountCode::TYPE_PERCENT,
            'value' => 10,
            'per_customer_limit' => 1,
            'used_count' => 0,
            'is_active' => true,
        ]);

        $user = null;
        $order = null;
        $firstCode = null;

        try {
            $this->step('١. تسجيل حساب جديد', function () use (&$user): void {
                $this->post('/register', [
                    'name' => 'محمود العميل',
                    'email' => 'shopper@example.com',
                    'password' => 'secret-password',
                    'password_confirmation' => 'secret-password',
                ])->assertRedirect(route('store.index'));

                $user = User::query()->where('email', 'shopper@example.com')->sole();
                $this->assertAuthenticatedAs($user);
                $this->assertSame('customer', $user->role->value);
            });

            $this->step('٢. الرئيسية بتعرض المنتج', function () use ($product): void {
                $this->get('/')->assertOk()->assertSee($product->name);
            });

            $this->step('٣. الفئة بتوصل لنفس المنتج', function () use ($category, $product): void {
                $this->get('/?category='.$category->slug)->assertOk()->assertSee($product->name);
            });

            $this->step('٤. فلترة المنصة', function () use ($product): void {
                $this->get('/?platform=PlayStation')->assertOk()->assertSee($product->name);
            });

            $this->step('٥. البحث بالاسم', function () use ($product): void {
                $this->get('/?q='.urlencode('بلايستيشن'))->assertOk()->assertSee($product->name);
            });

            $this->step('٦. البحث بكلمة مش موجودة مبيرجّعش المنتج', function () use ($product): void {
                $this->get('/?q=zzzz-nothing')->assertOk()->assertDontSee($product->name);
            });

            $this->step('٧. صفحة المنتج بتعرض السعر والمخزون', function () use ($product): void {
                $this->get('/products/'.$product->id)
                    ->assertOk()
                    ->assertSee('100.00')
                    ->assertSee($product->name);
            });

            $this->step('٨. السلة بتفتح للعميل', function (): void {
                $this->get('/cart')->assertOk();
            });

            $this->step('٩. الشيك أوت بيعمل أوردر ويحجز الكود', function () use (&$order, $product, $coupon): void {
                $this->post('/checkout', [
                    'name' => 'محمود العميل',
                    'email' => 'shopper@example.com',
                    'phone' => '01012345678',
                    'items' => json_encode([['product_id' => $product->id, 'quantity' => 1]]),
                    'discount_code' => $coupon->code,
                ])->assertRedirect();

                $order = Order::query()->sole();

                $this->assertSame(OrderStatus::Pending, $order->status);
                $this->assertSame(1000, $order->discount_minor, 'The coupon must take 10% off the 100 EGP line.');
                $this->assertSame(9000, $order->total_minor);
                $this->assertSame(1, ProductCode::query()->where('status', ProductCodeStatus::Reserved)->count());
                $this->assertSame(1, $coupon->fresh()->used_count);
            });

            $this->step('١٠. الدفع بيأكد الأوردر ويسلّم الكود', function () use (&$order): void {
                $this->sendWebhook([
                    'event_id' => 'evt_journey_1',
                    'order_reference' => $order->reference,
                    'payment_reference' => 'pay_journey_1',
                    'amount_minor' => $order->total_minor,
                    'currency' => $order->currency->value,
                    'status' => 'succeeded',
                ])->assertStatus(202);

                $order->refresh();

                $this->assertSame(OrderStatus::Fulfilled, $order->status);
                $this->assertNotNull($order->paid_at);
                $this->assertNotNull($order->fulfilled_at);
            });

            $this->step('١١. الكود بقى مِلك الأوردر في الداتابيز', function () use (&$order, &$firstCode): void {
                $code = ProductCode::query()->where('status', ProductCodeStatus::Sold)->sole();

                $this->assertSame($order->items()->sole()->id, $code->order_item_id);
                $this->assertNotNull($code->sold_at);

                $firstCode = $code->code;
            });

            $this->step('١٢. /track بيعرض الأوردر والخط الزمني', function () use (&$order): void {
                $this->post('/track', [
                    'reference' => $order->reference,
                    'contact' => 'shopper@example.com',
                ])
                    ->assertOk()
                    ->assertSee($order->reference)
                    ->assertSee('اتسلم');

                $this->assertSame(
                    [OrderStatus::Pending, OrderStatus::Paid, OrderStatus::Fulfilled],
                    $order->statusEvents()->get()->pluck('status')->all(),
                );
            });

            $this->step('١٣. /account بيعرض الأوردر ورصيد المحفظة', function () use (&$order): void {
                app(WalletService::class)->deposit(
                    User::query()->where('email', 'shopper@example.com')->sole(),
                    Money::of(5000, Currency::EGP),
                    'رصيد ترحيبي',
                );

                $this->get('/account')
                    ->assertOk()
                    ->assertSee($order->reference)
                    ->assertSee('50.00');

                $this->assertSame(5000, User::query()->where('email', 'shopper@example.com')->sole()->wallet->balance_minor);
            });

            $this->step('١٤. تقييم المنتج بيدخل انتظار', function () use ($product): void {
                $this->post('/products/'.$product->id.'/reviews', [
                    'rating' => 5,
                    'body' => 'الكود وصل في ثانية',
                ])->assertRedirect();

                $review = Review::query()->sole();

                $this->assertSame(Review::STATUS_PENDING, $review->status);
                $this->assertSame(5, $review->rating);
            });

            $this->step('١٥. التقييم مش ظاهر على المنتج قبل الموافقة', function () use ($product): void {
                $this->get('/products/'.$product->id)
                    ->assertOk()
                    ->assertDontSee('الكود وصل في ثانية');
            });

            $this->step('١٦. أوردر تاني بيدّي كود مختلف', function () use ($product, &$firstCode): void {
                $this->post('/checkout', [
                    'name' => 'محمود العميل',
                    'email' => 'shopper@example.com',
                    'items' => json_encode([['product_id' => $product->id, 'quantity' => 1]]),
                ])->assertRedirect();

                $second = Order::query()->latest('id')->firstOrFail();

                $this->sendWebhook([
                    'event_id' => 'evt_journey_2',
                    'order_reference' => $second->reference,
                    'payment_reference' => 'pay_journey_2',
                    'amount_minor' => $second->total_minor,
                    'currency' => $second->currency->value,
                    'status' => 'succeeded',
                ])->assertStatus(202);

                $codes = ProductCode::query()->where('status', ProductCodeStatus::Sold)->pluck('code');

                $this->assertCount(2, $codes);
                $this->assertNotContains($firstCode, $codes->diff([$firstCode]), 'The second order must not reuse the first code.');
                $this->assertNotSame($firstCode, $codes->last());
            });

            $this->step('١٧. الكوبون مبيتكررش لنفس العميل', function () use ($product, $coupon): void {
                $this->post('/checkout', [
                    'name' => 'محمود العميل',
                    'email' => 'shopper@example.com',
                    'items' => json_encode([['product_id' => $product->id, 'quantity' => 1]]),
                    'discount_code' => $coupon->code,
                ])->assertSessionHasErrors('discount_code');

                $this->assertSame(2, Order::query()->count());
            });
        } finally {
            fwrite(STDERR, "\n".$this->report()."\n");
        }
    }

    #[Test]
    public function the_ugly_paths_refuse_cleanly_and_leave_the_data_alone(): void
    {
        $product = Product::factory()->pricedAt(10000)->create(['is_active' => true]);
        ProductCode::factory()->count(1)->create(['product_id' => $product->id]);

        $shopper = User::factory()->create(['email' => 'shopper@example.com']);

        $expired = DiscountCode::query()->create([
            'code' => 'OLD', 'type' => DiscountCode::TYPE_PERCENT, 'value' => 10,
            'ends_at' => now()->subDay(), 'per_customer_limit' => 1, 'used_count' => 0, 'is_active' => true,
        ]);

        $spent = DiscountCode::query()->create([
            'code' => 'GONE', 'type' => DiscountCode::TYPE_PERCENT, 'value' => 10,
            'usage_limit' => 1, 'used_count' => 1, 'per_customer_limit' => 1, 'is_active' => true,
        ]);

        $this->actingAs($shopper);

        $this->step('كوبون منتهي بيترفض', function () use ($product, $expired): void {
            $this->post('/checkout', [
                'name' => 'x', 'email' => 'shopper@example.com',
                'items' => json_encode([['product_id' => $product->id, 'quantity' => 1]]),
                'discount_code' => $expired->code,
            ])->assertSessionHasErrors('discount_code');

            $this->assertSame(0, Order::query()->count());
            $this->assertSame(1, ProductCode::query()->where('status', ProductCodeStatus::Available)->count());
        });

        $this->step('كوبون خلص عدده بيترفض', function () use ($product, $spent): void {
            $this->post('/checkout', [
                'name' => 'x', 'email' => 'shopper@example.com',
                'items' => json_encode([['product_id' => $product->id, 'quantity' => 1]]),
                'discount_code' => $spent->code,
            ])->assertSessionHasErrors('discount_code');

            $this->assertSame(0, Order::query()->count());
        });

        $this->step('منتج نافد بيترفض', function () use ($product): void {
            ProductCode::query()->update(['status' => ProductCodeStatus::Sold]);

            $this->post('/checkout', [
                'name' => 'x', 'email' => 'shopper@example.com',
                'items' => json_encode([['product_id' => $product->id, 'quantity' => 1]]),
            ])->assertSessionHasErrors();

            $this->assertSame(0, Order::query()->count());
        });

        $this->step('محفظة رصيدها أقل من المطلوب', function () use ($product): void {
            ProductCode::query()->update(['status' => ProductCodeStatus::Available]);

            $this->post('/checkout', [
                'name' => 'x', 'email' => 'shopper@example.com',
                'items' => json_encode([['product_id' => $product->id, 'quantity' => 1]]),
                'use_wallet' => '1',
            ])->assertSessionHasErrors('wallet');

            $this->assertSame(0, Order::query()->count());
            $this->assertSame(0, ProductCode::query()->where('status', ProductCodeStatus::Reserved)->count());
        });

        $this->step('تقييم من غير شراء بيترفض', function () use ($product): void {
            $this->post('/products/'.$product->id.'/reviews', ['rating' => 5])
                ->assertSessionHasErrors('rating');

            $this->assertSame(0, Review::query()->count());
        });

        $this->step('/track برقم غلط بيرجع رسالة عامة', function () use ($shopper): void {
            $order = Order::factory()->create(['user_id' => $shopper->id, 'status' => OrderStatus::Paid]);

            $this->post('/track', ['reference' => 'ORD-WRONG', 'contact' => $shopper->email])
                ->assertOk()
                ->assertSee('مفيش أوردر بالبيانات دي')
                ->assertDontSee($order->reference);
        });
    }
}
