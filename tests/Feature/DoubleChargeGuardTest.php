<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\OrderPaid;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\PaymentService;
use App\Services\WalletService;
use App\Support\Money;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The two double-charge races the review found, and the guards that now stop
 * them.
 *
 * A concurrency test needs two real connections, which SQLite does not give us,
 * so the guard is tested where it is strongest: the database refuses a second
 * purchase row for one order, and the service asks its question after taking
 * the lock instead of before.
 */
class DoubleChargeGuardTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_database_refuses_a_second_wallet_charge_for_one_order(): void
    {
        $user = User::factory()->create();
        $wallet = Wallet::query()->create([
            'user_id' => $user->id,
            'currency' => Currency::EGP,
            'balance_minor' => 100000,
        ]);

        $order = Order::factory()->create(['user_id' => $user->id, 'total_minor' => 10000]);

        $row = [
            'wallet_id' => $wallet->id,
            'user_id' => $user->id,
            'type' => WalletTransaction::TYPE_PURCHASE,
            'amount_minor' => -10000,
            'balance_after_minor' => 90000,
            'currency' => Currency::EGP->value,
            'order_id' => $order->id,
        ];

        WalletTransaction::query()->create($row);

        $this->expectException(QueryException::class);

        WalletTransaction::query()->create($row);
    }

    #[Test]
    public function a_second_charge_on_the_same_order_is_refused_by_the_service(): void
    {
        $user = User::factory()->create();
        app(WalletService::class)->deposit($user, Money::of(100000, Currency::EGP));

        $order = Order::factory()->create(['user_id' => $user->id, 'total_minor' => 10000]);

        $charged = app(WalletService::class)->charge($user, $order, Money::of(10000, Currency::EGP));

        $this->assertSame(10000, $charged->minor);
        $this->assertSame(90000, Wallet::query()->where('user_id', $user->id)->value('balance_minor'));

        try {
            app(WalletService::class)->charge($user, $order, Money::of(10000, Currency::EGP));
            $this->fail('The same order was charged twice.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('اتخصم', $exception->errors()['wallet'][0]);
        }

        // One purchase row, one deduction.
        $this->assertSame(1, WalletTransaction::query()->where('order_id', $order->id)->count());
        $this->assertSame(90000, Wallet::query()->where('user_id', $user->id)->value('balance_minor'));
    }

    #[Test]
    public function settling_one_order_twice_leaves_one_payment_and_one_event(): void
    {
        Event::fake([OrderPaid::class]);

        $order = Order::factory()->create([
            'status' => OrderStatus::Pending,
            'total_minor' => 10000,
            'currency' => Currency::EGP,
        ]);

        $service = app(PaymentService::class);
        $service->markPaid($order);

        // Nine more callbacks for the same order: the order is already paid, so
        // every one of them is refused instead of writing another row.
        foreach (range(1, 9) as $ignored) {
            try {
                $service->markPaid($order->refresh());
            } catch (\Throwable) {
                // expected
            }
        }

        $this->assertSame(1, Payment::query()->where('order_id', $order->id)->count());
        $this->assertSame(1, Payment::query()->where('order_id', $order->id)->where('status', PaymentStatus::Succeeded)->count());
        Event::assertDispatchedTimes(OrderPaid::class, 1);
    }

    #[Test]
    public function the_login_throttle_speaks_arabic(): void
    {
        $user = User::factory()->create(['email' => 'shopper@topup.test']);

        foreach (range(1, 5) as $ignored) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);
        }

        $response = $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);

        // The sixth attempt is refused outright, not with a form error.
        $response->assertStatus(429);
        $this->assertStringContainsString('محاولات دخول كتير', $response->getContent());
    }

    #[Test]
    public function throttling_counts_in_an_atomic_store(): void
    {
        // The file store reads, adds one and writes back, so parallel attempts
        // can all read the same count. Anything else is atomic.
        $this->assertNotSame('file', config('cache.limiter'));
    }
}
