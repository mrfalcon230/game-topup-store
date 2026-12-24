<?php

namespace App\Services;

use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Enums\ProductCodeStatus;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\InvalidOrderTransitionException;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCode;
use App\Models\User;
use App\Support\Money;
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
    ) {}

    /**
     * @param  array<int, array{product_id: int, quantity: int}>  $lines
     */
    public function create(User $user, array $lines, ?string $discountCode = null): Order
    {
        // Under a burst of buyers two transactions can collide on the write
        // lock. That is a retry, not a failure: the second attempt re-reads
        // stock and either succeeds or reports it honestly.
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

                // Claim the codes for this line under a row lock. If another
                // request got there first, this one fails instead of overselling.
                $codes = ProductCode::query()
                    ->where('product_id', $product->id)
                    ->where('status', ProductCodeStatus::Available)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->limit($quantity)
                    ->get();

                if ($codes->count() < $quantity) {
                    throw InsufficientStockException::forProduct(
                        $product->name,
                        $quantity,
                        $codes->count(),
                    );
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
                $reserved[$product->id] = $codes->pluck('id')->all();
            }

            /** @var Currency $currency */
            $subtotal ??= Money::of(0, $currency ?? Currency::EGP);

            $discount = $this->discounts->resolve($discountCode, $user, $subtotal, $discountable);
            $total = $subtotal->subtract($discount['amount']);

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
                ]);

                ProductCode::query()
                    ->whereIn('id', $reserved[$product->id])
                    ->update([
                        'status' => ProductCodeStatus::Reserved,
                        'order_item_id' => $item->id,
                        'reserved_at' => now(),
                    ]);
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
        });

        return $order->refresh()->load('items', 'payment');
    }
}
