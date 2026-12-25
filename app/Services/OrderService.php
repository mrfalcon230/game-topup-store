<?php

namespace App\Services;

use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Enums\ProductCodeStatus;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\InvalidOrderTransitionException;
use App\Models\DiscountCode;
use App\Models\DiscountRedemption;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCode;
use App\Models\User;
use App\Support\Money;
use App\Support\PlayerId;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates and cancels orders. Prices always come from the database, never from
 * the request body, and stock is reserved in the same transaction that writes
 * the order so two shoppers can never be sold the same code.
 */
class OrderService
{
    public function __construct(
        private readonly CurrencyService $currencies,
        private readonly DiscountService $discounts,
        private readonly WalletService $wallets,
        private readonly StockClaimer $stock,
    ) {}

    /**
     * @param  array<int, array{product_id: int, quantity: int}>  $lines
     */
    public function create(User $user, array $lines, ?string $discountCode = null): Order
    {
        // Under a burst of buyers two transactions can collide on the write
        // lock. That is a retry, not a failure: the second attempt re-reads
        // stock and either succeeds or reports it honestly.
        //
        // SQLite only, and deliberately: `database is locked` is its message.
        // MySQL's deadlocks and lock-wait timeouts are not retried here — a
        // blanket retry on a server database hides real errors behind three
        // silent attempts.
        return retry(
            times: 6,
            callback: fn (): Order => $this->createOrder($user, $lines, $discountCode),
            sleepMilliseconds: fn (int $attempt): int => $attempt * 100,
            when: fn (\Throwable $e): bool => $e instanceof QueryException
                && (str_contains($e->getMessage(), 'database is locked')
                    || str_contains($e->getMessage(), 'database table is locked')),
        );
    }

    /**
     * @param  array<int, array{product_id: int, quantity: int}>  $lines
     */
    private function createOrder(User $user, array $lines, ?string $discountCode = null): Order
    {
        return DB::transaction(function () use ($user, $lines, $discountCode): Order {
            $products = Product::query()
                ->active()
                ->whereIn('id', array_column($lines, 'product_id'))
                ->get()
                ->keyBy('id');

            $currency = null;
            $subtotal = null;
            $reserved = [];
            $discountable = [];

            foreach ($lines as $index => $line) {
                // The API validates through a FormRequest and the web checkout
                // validates its JSON cart; this is the last gate, so no caller
                // can hand the stock query a quantity it cannot use.
                $quantity = filter_var($line['quantity'] ?? null, FILTER_VALIDATE_INT);

                if ($quantity === false || $quantity < 1 || $quantity > 10) {
                    throw ValidationException::withMessages([
                        "items.{$index}.quantity" => 'Quantity must be a whole number between 1 and 10.',
                    ]);
                }

                $product = $products->get($line['product_id']);

                if ($product === null) {
                    throw ValidationException::withMessages([
                        "items.{$index}.product_id" => 'This product is not available for sale.',
                    ]);
                }

                // A player-ID product has no code to hold: the seller tops the
                // account up by hand. The only thing to check is the ID itself.
                if ($product->isPlayerId()) {
                    $problem = PlayerId::problem(
                        $line['player_id'] ?? null,
                        $product->player_id_min,
                        $product->player_id_max,
                    );

                    if ($problem !== null) {
                        throw ValidationException::withMessages([
                            "items.{$index}.player_id" => $problem,
                        ]);
                    }
                } else {
                    // Claim the codes for this line: read them under a lock,
                    // then move only the ones still available. Losing the race
                    // means zero rows moved, and the whole order is refused.
                    $candidates = $this->stock->candidates($product, $quantity);

                    if ($candidates->count() < $quantity) {
                        throw InsufficientStockException::forProduct(
                            $product->name,
                            $quantity,
                            $candidates->count(),
                        );
                    }

                    $this->stock->claim($product, $candidates->all(), $quantity);
                    $reserved[$product->id] = $candidates->all();
                }

                if ($currency === null) {
                    $currency = $product->currency;
                } elseif ($currency !== $product->currency) {
                    throw ValidationException::withMessages([
                        "items.{$index}.product_id" => 'All items in an order must use the same currency.',
                    ]);
                }

                $unit = $this->currencies->convert(Money::of($product->price_minor, $product->currency));
                $lineTotal = $unit->multiply($quantity);
                $subtotal = $subtotal === null ? $lineTotal : $subtotal->add($lineTotal);
                $discountable[] = ['product_id' => $product->id, 'line_total' => $lineTotal];
            }

            /** @var Currency $currency */
            $subtotal ??= Money::of(0, $currency ?? Currency::EGP);

            $discount = $this->discounts->resolve($discountCode, $user, $subtotal, $discountable);
            $total = $subtotal->subtract($discount['amount']);

            $seen = [];
            foreach ($lines as $index => $line) {
                $productId = (int) $line['product_id'];

                if (isset($seen[$productId])) {
                    // Two lines for one product: the reservation map is keyed by
                    // product, so the second line would overwrite the first and
                    // both lines would claim the same codes — the shopper pays
                    // twice and half the codes stay reserved forever.
                    throw ValidationException::withMessages([
                        "items.{$index}.product_id" => 'المنتج مكرر في الطلب. اجمع الكمية في سطر واحد.',
                    ]);
                }

                $seen[$productId] = true;
            }

            $order = Order::create([
                'user_id' => $user->id,
                'status' => OrderStatus::Pending,
                'currency' => $subtotal->currency,
                // Snapshot: the rate the shopper saw stays with the order.
                'exchange_rate' => $this->currencies->rate($subtotal->currency),
                'discount_code_id' => $discount['code']?->id,
                'subtotal_minor' => $subtotal->minor,
                'discount_minor' => $discount['amount']->minor,
                'total_minor' => $total->minor,
            ]);

            foreach ($lines as $line) {
                $product = $products->get($line['product_id']);
                $quantity = (int) $line['quantity'];
                $unit = $this->currencies->convert(Money::of($product->price_minor, $product->currency));
                $lineTotal = $unit->multiply($quantity);

                $item = $order->items()->create([
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'unit_price_minor' => $unit->minor,
                    'quantity' => $quantity,
                    'line_total_minor' => $lineTotal->minor,
                    'player_id' => $product->isPlayerId()
                        ? PlayerId::normalize($line['player_id'] ?? null)
                        : null,
                ]);

                if (! $product->isPlayerId()) {
                    ProductCode::query()
                        ->whereIn('id', $reserved[$product->id] ?? [])
                        ->update(['order_item_id' => $item->id]);
                }
            }

            if ($discount['code'] !== null) {
                $this->discounts->redeem($discount['code'], $user, $order, $discount['amount']);
            }

            return $order->load('items', 'payment');
        });
    }

    public function cancel(Order $order): Order
    {
        DB::transaction(function () use ($order): void {
            // The order row is the lock: fifty concurrent cancels must produce
            // one cancellation and one set of side effects, not fifty.
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->canTransitionTo(OrderStatus::Cancelled)) {
                throw InvalidOrderTransitionException::between($locked->status, OrderStatus::Cancelled);
            }

            $order->setRawAttributes($locked->getAttributes(), true);

            // Give the held codes back so the next shopper can buy them.
            ProductCode::query()
                ->whereIn('order_item_id', $order->items()->pluck('id'))
                ->where('status', ProductCodeStatus::Reserved)
                ->update([
                    'status' => ProductCodeStatus::Available,
                    'order_item_id' => null,
                    'reserved_at' => null,
                ]);

            $order->update([
                'status' => OrderStatus::Cancelled,
                'cancelled_at' => now(),
            ]);

            // Whatever the wallet covered goes back to the wallet.
            $this->wallets->refund($order);

            // A coupon spent on an order that never got paid has to come back:
            // the code was redeemed when the order was created, so a cancelled
            // order used to burn both the global counter and the customer's own
            // allowance for a purchase that never happened.
            $redemption = DiscountRedemption::query()->where('order_id', $order->id)->first();

            if ($redemption !== null) {
                DiscountCode::query()
                    ->whereKey($redemption->discount_code_id)
                    ->where('used_count', '>', 0)
                    ->decrement('used_count');

                $redemption->delete();
            }
        });

        return $order->refresh()->load('items', 'payment');
    }

    /**
     * Refunds a paid or delivered order.
     *
     * The decision the shop lives with is what happens to the codes:
     *
     * - A code the customer already saw is **burned**. It is out in the world;
     *   putting it back on the shelf would sell the same code twice.
     * - A code that was never handed over goes back to `available`, because
     *   nobody has seen it and the stock is real.
     *
     * A delivered order (`fulfilled`) always had its codes shown, so a refund
     * there burns them. A paid-but-undelivered order returns them.
     */
    public function refund(Order $order): Order
    {
        DB::transaction(function () use ($order): void {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->canTransitionTo(OrderStatus::Refunded)) {
                throw InvalidOrderTransitionException::between($locked->status, OrderStatus::Refunded);
            }

            $delivered = $locked->status === OrderStatus::Fulfilled;

            $order->setRawAttributes($locked->getAttributes(), true);

            ProductCode::query()
                ->whereIn('order_item_id', $order->items()->pluck('id'))
                ->when($delivered, fn ($query) => $query->where('status', ProductCodeStatus::Sold))
                ->when(! $delivered, fn ($query) => $query->where('status', ProductCodeStatus::Reserved))
                ->update($delivered
                    ? ['status' => ProductCodeStatus::Burned]
                    : [
                        'status' => ProductCodeStatus::Available,
                        'order_item_id' => null,
                        'reserved_at' => null,
                    ]);

            $order->update([
                'status' => OrderStatus::Refunded,
                'refunded_at' => now(),
            ]);

            // Money that came from the wallet goes back to the wallet. A card
            // payment is refunded at the gateway by the owner, and the panel
            // says so on the order.
            $this->wallets->refund($order);
        });

        return $order->refresh()->load('items', 'payment');
    }
}
