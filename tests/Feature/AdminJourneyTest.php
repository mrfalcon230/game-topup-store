<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Enums\ProductCodeStatus;
use App\Models\ActivityLog;
use App\Models\DiscountCode;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCode;
use App\Models\Review;
use App\Models\User;
use App\Services\ReviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * One owner, one evening: open the panel, put a product up, take an order,
 * run a coupon, approve a review, move some credit, and read the log of it all
 * afterwards — over HTTP, with the database checked after every step.
 */
class AdminJourneyTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, array{step: string, result: string}> */
    private array $journey = [];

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

    /**
     * Back to the owner's session: the journey also browses as the customer,
     * and a step must not run under the wrong hat.
     */
    private function asOwner(): static
    {
        return $this->actingAs(User::query()->where('email', 'owner@example.com')->sole());
    }

    private function report(): string
    {
        $lines = ['رحلة الأدمن:'];

        foreach ($this->journey as $entry) {
            $lines[] = ' - '.$entry['step'].' → '.$entry['result'];
        }

        return implode("\n", $lines);
    }

    #[Test]
    public function the_owner_runs_the_store_from_the_panel(): void
    {
        Cache::flush();

        $admin = User::factory()->create([
            'name' => 'أمين المتجر',
            'email' => 'owner@example.com',
            'password' => 'owner-password',
            'role' => 'admin',
        ]);

        $product = null;
        $customer = null;
        $order = null;
        $coupon = null;

        try {
            $this->step('١. دخول لوحة التحكم', function () use ($admin): void {
                $this->post('/login', [
                    'email' => 'owner@example.com',
                    'password' => 'owner-password',
                ])->assertRedirect();

                $this->assertAuthenticatedAs($admin);
                $this->get('/admin')->assertOk()->assertSee('أوردرات النهاردة');
            });

            $this->step('٢. إنشاء منتج جديد', function () use (&$product): void {
                $this->post('/admin/products', [
                    'name' => 'بطاقة ستيم ٥٠ دولار',
                    'sku' => 'STEAM-50',
                    'platform' => 'Steam',
                    'price' => '500',
                    'description' => 'كود يوصلك على طول.',
                    'is_active' => '1',
                ])->assertRedirect();

                $product = Product::query()->where('sku', 'STEAM-50')->sole();

                $this->assertSame(50000, $product->price_minor);
                $this->assertTrue($product->is_active);
            });

            $this->step('٣. إضافة أكواد للمخزون', function () use (&$product): void {
                $this->post('/admin/codes', [
                    'product_id' => $product->id,
                    'codes' => "STEAM-AAA-111\nSTEAM-BBB-222\nSTEAM-CCC-333",
                ])->assertRedirect();

                $this->assertSame(3, ProductCode::query()->where('product_id', $product->id)->count());
                $this->assertSame(3, ProductCode::query()->where('status', ProductCodeStatus::Available)->count());
            });

            $this->step('٤. المنتج ظاهر للعميل بعد النشر', function () use (&$product): void {
                $this->get('/products/'.$product->id)->assertOk()->assertSee('بطاقة ستيم ٥٠ دولار');
            });

            $this->step('٥. إيقاف المنتج بيخفيه عن العميل', function () use (&$product): void {
                $this->put('/admin/products/'.$product->id, [
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'platform' => $product->platform,
                    'price' => '500',
                    'is_active' => '0',
                ])->assertRedirect();

                $this->assertFalse($product->fresh()->is_active);
                $this->get('/products/'.$product->id)->assertNotFound();
            });

            $this->step('٦. إرجاع المنتج للبيع', function () use (&$product): void {
                $this->put('/admin/products/'.$product->id, [
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'platform' => $product->platform,
                    'price' => '500',
                    'is_active' => '1',
                ])->assertRedirect();

                $this->assertTrue($product->fresh()->is_active);
            });

            $this->step('٧. العميل بيعمل أوردر', function () use (&$customer, &$order, &$product): void {
                $customer = User::factory()->create(['email' => 'buyer@example.com']);

                $this->actingAs($customer)->post('/checkout', [
                    'name' => 'مشتري',
                    'email' => 'buyer@example.com',
                    'items' => json_encode([['product_id' => $product->id, 'quantity' => 1]]),
                ])->assertRedirect();

                $order = Order::query()->sole();

                $this->assertSame(OrderStatus::Pending, $order->status);
                $this->assertSame(50000, $order->total_minor);
            });

            $this->step('٨. الأدمن بيأكد الدفع والكود بيتسلم', function () use (&$order, &$customer): void {
                $this->actingAs(User::query()->where('email', 'owner@example.com')->sole())
                    ->post('/admin/orders/'.$order->id.'/confirm')
                    ->assertRedirect();

                $order->refresh();

                $this->assertSame(OrderStatus::Fulfilled, $order->status);

                $code = ProductCode::query()->where('status', ProductCodeStatus::Sold)->sole();
                $this->assertSame($order->items()->sole()->id, $code->order_item_id);

                // And the buyer can read it on their own order page.
                $this->actingAs($customer)
                    ->get('/orders/'.$order->reference)
                    ->assertOk()
                    ->assertSee($code->code);
            });

            $this->step('٩. الأدمن بيعمل كوبون', function () use (&$coupon): void {
                $this->asOwner()->post('/admin/coupons', [
                    'code' => 'EID25',
                    'type' => 'percent',
                    'value' => '25',
                    'usage_limit' => '1',
                    'per_customer_limit' => '1',
                    'is_active' => '1',
                ])->assertRedirect();

                $coupon = DiscountCode::query()->where('code', 'EID25')->sole();

                $this->assertSame(25, $coupon->value);
                $this->assertSame(1, $coupon->usage_limit);
            });

            $this->step('١٠. العميل بيستخدم الكوبون والخصم بيتحسب صح', function () use (&$coupon, &$product, &$customer): void {
                $this->actingAs($customer)->post('/checkout', [
                    'name' => 'مشتري',
                    'email' => 'buyer@example.com',
                    'items' => json_encode([['product_id' => $product->id, 'quantity' => 1]]),
                    'discount_code' => $coupon->code,
                ])->assertRedirect();

                $discounted = Order::query()->latest('id')->firstOrFail();

                $this->assertSame(12500, $discounted->discount_minor);
                $this->assertSame(37500, $discounted->total_minor);
                $this->assertSame(1, $coupon->fresh()->used_count);
            });

            $this->step('١١. الكوبون بعد ما خلص عدده بيترفض', function () use (&$coupon, &$product, &$customer): void {
                $this->actingAs($customer)->post('/checkout', [
                    'name' => 'مشتري',
                    'email' => 'buyer@example.com',
                    'items' => json_encode([['product_id' => $product->id, 'quantity' => 1]]),
                    'discount_code' => $coupon->code,
                ])->assertSessionHasErrors('discount_code');

                $this->assertSame(2, Order::query()->count());
            });

            $this->step('١٢. الأدمن بيوافق على تقييم فيظهر، ويرفض واحد فميظهرش', function () use (&$product, &$customer): void {
                $reviews = app(ReviewService::class);
                $good = $reviews->submit($customer, $product, 5, 'خدمة ممتازة');

                // A second buyer, because a review needs a purchase behind it.
                $secondBuyer = User::factory()->create();
                $secondOrder = Order::factory()->create([
                    'user_id' => $secondBuyer->id,
                    'status' => OrderStatus::Paid,
                    'currency' => Currency::EGP,
                    'subtotal_minor' => 50000,
                    'total_minor' => 50000,
                ]);
                $secondOrder->items()->create([
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'unit_price_minor' => 50000,
                    'quantity' => 1,
                    'line_total_minor' => 50000,
                ]);

                $bad = $reviews->submit($secondBuyer, $product, 1, 'كلام وحش');

                $this->asOwner()
                    ->post('/admin/reviews/'.$good->id.'/approve')
                    ->assertRedirect();

                $this->post('/admin/reviews/'.$bad->id.'/reject')->assertRedirect();

                $this->assertSame(Review::STATUS_APPROVED, $good->fresh()->status);
                $this->assertSame(Review::STATUS_REJECTED, $bad->fresh()->status);

                $this->get('/products/'.$product->id)
                    ->assertOk()
                    ->assertSee('خدمة ممتازة')
                    ->assertDontSee('كلام وحش');
            });

            $this->step('١٣. الأدمن بيضيف رصيد بسبب مكتوب', function () use (&$customer): void {
                $this->asOwner()
                    ->post('/admin/wallets/'.$customer->id.'/adjust', [
                        'direction' => 'add',
                        'amount' => '100',
                        'reason' => 'تعويض تأخير',
                    ])->assertRedirect();

                $this->assertSame(10000, $customer->fresh()->wallet->balance_minor);

                $this->assertDatabaseHas('wallet_transactions', [
                    'user_id' => $customer->id,
                    'amount_minor' => 10000,
                    'note' => 'تعويض تأخير',
                ]);
            });

            $this->step('١٤. سجل الأدمن فيه كل اللي حصل بقبل وبعد', function () use (&$product): void {
                $logs = ActivityLog::query()
                    ->where('subject_type', Product::class)
                    ->where('subject_id', $product->id)
                    ->where('action', ActivityLog::ACTION_UPDATED)
                    ->get();

                $priceChange = $logs->first(fn (ActivityLog $log) => isset($log->changes['after']['is_active']));
                $this->assertNotNull($priceChange, 'The on/off switch must be in the log.');
                $this->assertSame(true, (bool) $priceChange->changes['before']['is_active']);
                $this->assertSame(false, (bool) $priceChange->changes['after']['is_active']);

                // The screen is Arabic: the owner reads «مفعّل», not the column
                // name the audit trail stores.
                $this->asOwner()
                    ->get('/admin/activity')
                    ->assertOk()
                    ->assertSee('سجل العمليات')
                    ->assertSee('مفعّل')
                    ->assertDontSee('is_active');
            });

            $this->step('١٥. تغيير هامش العملة بيغيّر السعر اللي العميل بيشوفه', function () use (&$product, &$customer): void {
                $this->asOwner()
                    ->put('/admin/currencies/USD', [
                        'rate' => '0.02',
                        'enabled' => '1',
                        'margin_type' => 'percent',
                        'margin_value' => '50',
                    ])->assertRedirect();

                // 500 EGP at 0.02 = 10 USD, with a 50% margin = 15 USD.
                $this->actingAs($customer)->post('/currency', ['code' => 'USD']);

                $this->get('/products/'.$product->id)
                    ->assertOk()
                    ->assertSee('15.00')
                    ->assertSee('500.00');
            });
        } finally {
            fwrite(STDERR, "\n".$this->report()."\n");
        }
    }

    #[Test]
    public function the_panel_refuses_the_wrong_people_and_the_impossible_edits(): void
    {
        $customer = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->step('عميل عادي مش بيدخل اللوحة', function () use ($customer): void {
            $this->actingAs($customer)->get('/admin')->assertForbidden();
        });

        $this->step('منتج بسعر صفر بيترفض', function () use ($admin): void {
            $this->actingAs($admin)->post('/admin/products', [
                'name' => 'منتج غلط',
                'sku' => 'BAD-1',
                'platform' => 'Steam',
                'price' => '0',
            ])->assertSessionHasErrors('price');

            $this->assertSame(0, Product::query()->count());
        });

        $this->step('كوبون بنسبة أكبر من ١٠٠ بيترفض', function () use ($admin): void {
            $this->actingAs($admin)->post('/admin/coupons', [
                'code' => 'TOOMUCH',
                'type' => 'percent',
                'value' => '150',
            ])->assertSessionHasErrors('value');

            $this->assertSame(0, DiscountCode::query()->count());
        });

        $this->step('خصم أكتر من رصيد العميل بيترفض والرصيد مبيتغيرش', function () use ($admin, $customer): void {
            $this->actingAs($admin)->post('/admin/wallets/'.$customer->id.'/adjust', [
                'direction' => 'subtract',
                'amount' => '50',
                'reason' => 'تصحيح',
            ])->assertSessionHas('error');

            $this->assertNull($customer->fresh()->wallet?->balance_minor ?? null);
        });

        $this->step('تعديل من غير سبب بيترفض', function () use ($admin, $customer): void {
            $this->actingAs($admin)->post('/admin/wallets/'.$customer->id.'/adjust', [
                'direction' => 'add',
                'amount' => '10',
            ])->assertSessionHasErrors('reason');
        });
    }
}
