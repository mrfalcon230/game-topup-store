<?php

namespace Tests\Feature;

use App\Mail\AdminAlertMail;
use App\Mail\OrderDeliveredMail;
use App\Models\AdminAlert;
use App\Models\Product;
use App\Models\ProductCode;
use App\Models\Setting;
use App\Models\SupportTicket;
use App\Models\User;
use App\Payments\PaymentEvent;
use App\Services\OrderService;
use App\Services\PaymentService;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class NotificationsAndTicketsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->seed(CurrencySeeder::class);
        Mail::fake();
    }

    private function productWithStock(int $stock = 10): Product
    {
        $product = Product::factory()->create(['is_active' => true]);
        ProductCode::factory()->count($stock)->create(['product_id' => $product->id]);

        return $product;
    }

    #[Test]
    public function delivering_an_order_emails_the_codes_to_the_customer(): void
    {
        $customer = User::factory()->create();
        $product = $this->productWithStock();
        $order = app(OrderService::class)->create($customer, [['product_id' => $product->id, 'quantity' => 1]]);
        app(PaymentService::class)->markPaid($order);

        Mail::assertQueued(OrderDeliveredMail::class, fn (OrderDeliveredMail $mail) => $mail->order->id === $order->id);

        $html = (new OrderDeliveredMail($order->refresh()))->build()->render();
        $this->assertStringContainsString($product->name, $html);
        $this->assertStringContainsString($order->items->first()->codes->first()->code, $html);
    }

    #[Test]
    public function low_stock_raises_an_alert_for_the_admins(): void
    {
        Setting::put('low_stock_threshold', '3');

        $admin = User::factory()->admin()->create();
        $customer = User::factory()->create();
        $product = $this->productWithStock(3);
        $order = app(OrderService::class)->create($customer, [['product_id' => $product->id, 'quantity' => 1]]);
        app(PaymentService::class)->markPaid($order);

        $alert = AdminAlert::query()->where('type', AdminAlert::TYPE_LOW_STOCK)->firstOrFail();

        $this->assertStringContainsString($product->name, $alert->title);
        $this->assertSame(2, $alert->meta['remaining']);
        Mail::assertQueued(AdminAlertMail::class, fn (AdminAlertMail $mail) => $mail->hasTo($admin->email));
    }

    #[Test]
    public function a_failed_payment_raises_an_alert(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = User::factory()->create();
        $product = $this->productWithStock();
        $order = app(OrderService::class)->create($customer, [['product_id' => $product->id, 'quantity' => 1]]);

        app(PaymentService::class)->settle(new PaymentEvent(
            gateway: 'fakegateway',
            eventId: 'evt_failed_1',
            orderReference: $order->reference,
            status: 'failed',
            amountMinor: $order->total_minor,
            paymentReference: 'pay_1',
            raw: ['status' => 'failed'],
        ));

        $this->assertDatabaseHas('admin_alerts', ['type' => AdminAlert::TYPE_PAYMENT_FAILED]);
        Mail::assertQueued(AdminAlertMail::class);
    }

    #[Test]
    public function an_admin_can_read_and_clear_alerts(): void
    {
        AdminAlert::query()->create(['type' => AdminAlert::TYPE_LOW_STOCK, 'title' => 'مخزون']);
        Sanctum::actingAs(User::factory()->admin()->create());

        $id = $this->getJson('/api/v1/admin/alerts?unread=1')
            ->assertOk()
            ->json('data.0.id');

        $this->postJson("/api/v1/admin/alerts/{$id}/read")->assertOk();

        $this->assertSame(0, AdminAlert::query()->whereNull('read_at')->count());
    }

    #[Test]
    public function a_customer_opens_a_ticket_on_an_order_and_the_admin_replies(): void
    {
        $customer = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $product = $this->productWithStock();
        $order = app(OrderService::class)->create($customer, [['product_id' => $product->id, 'quantity' => 1]]);

        Sanctum::actingAs($customer);
        $ticketId = $this->postJson('/api/v1/tickets', [
            'subject' => 'الكود مش شغال',
            'body' => 'الكود بيرجّع رسالة خطأ.',
            'order_id' => $order->id,
        ])->assertCreated()->json('id');

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/tickets/{$ticketId}/messages", ['body' => 'جرّب الكود التاني.'])
            ->assertCreated();

        $ticket = SupportTicket::query()->findOrFail($ticketId);
        $this->assertSame(SupportTicket::STATUS_ANSWERED, $ticket->status);
        $this->assertSame(2, $ticket->messages()->count());
    }

    #[Test]
    public function a_customer_cannot_open_a_ticket_on_someone_elses_order(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $product = $this->productWithStock();
        $order = app(OrderService::class)->create($owner, [['product_id' => $product->id, 'quantity' => 1]]);

        Sanctum::actingAs($other);

        $this->postJson('/api/v1/tickets', [
            'subject' => 'استفسار',
            'body' => 'محتاج مساعدة.',
            'order_id' => $order->id,
        ])->assertForbidden();
    }

    #[Test]
    public function a_customer_cannot_read_another_customers_ticket(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $ticket = SupportTicket::query()->create([
            'user_id' => $owner->id,
            'subject' => 'تذكرة',
            'status' => SupportTicket::STATUS_OPEN,
        ]);

        Sanctum::actingAs($other);

        $this->getJson("/api/v1/tickets/{$ticket->id}")->assertForbidden();
    }

    #[Test]
    public function a_closed_ticket_refuses_new_messages(): void
    {
        $customer = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $ticket = SupportTicket::query()->create([
            'user_id' => $customer->id,
            'subject' => 'تذكرة',
            'status' => SupportTicket::STATUS_OPEN,
        ]);

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/tickets/{$ticket->id}/close")->assertOk();

        Sanctum::actingAs($customer);
        $this->postJson("/api/v1/tickets/{$ticket->id}/messages", ['body' => 'رد'])
            ->assertStatus(422);
    }
}
