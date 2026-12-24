<?php

namespace App\Services;

use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\InvalidOrderTransitionException;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates and cancels orders. Prices always come from the database, never from
 * the request body, and every line is written inside one transaction.
 */
class OrderService
{
    /**
     * @param  array<int, array{product_id: int, quantity: int}>  $lines
     */
    public function create(User $user, array $lines): Order
    {
        $products = Product::query()
            ->active()
            ->whereIn('id', array_column($lines, 'product_id'))
            ->withCount(['codes as available_codes_count' => fn ($query) => $query->where('status', 'available')])
            ->get()
            ->keyBy('id');

        $currency = null;
        $subtotal = null;

        foreach ($lines as $index => $line) {
            $product = $products->get($line['product_id']);

            if ($product === null) {
                throw ValidationException::withMessages([
                    "items.{$index}.product_id" => 'This product is not available for sale.',
                ]);
            }

            if ($product->available_codes_count < $line['quantity']) {
                throw InsufficientStockException::forProduct(
                    $product->name,
                    $line['quantity'],
                    $product->available_codes_count,
                );
            }

            // An order is settled in a single currency; mixing currencies in
            // one order is a bug in the client, not something to convert.
            if ($currency === null) {
                $currency = $product->currency;
            } elseif ($currency !== $product->currency) {
                throw ValidationException::withMessages([
                    "items.{$index}.product_id" => 'All items in an order must use the same currency.',
                ]);
            }

            $lineTotal = Money::of($product->price_minor, $product->currency)->multiply($line['quantity']);
            $subtotal = $subtotal === null ? $lineTotal : $subtotal->add($lineTotal);
        }

        /** @var Currency $currency */
        $subtotal ??= Money::of(0, $currency ?? Currency::EGP);

        return DB::transaction(function () use ($user, $lines, $products, $subtotal): Order {
            $order = Order::create([
                'user_id' => $user->id,
                'status' => OrderStatus::Pending,
                'currency' => $subtotal->currency,
                'subtotal_minor' => $subtotal->minor,
                'total_minor' => $subtotal->minor,
            ]);

            foreach ($lines as $line) {
                $product = $products->get($line['product_id']);
                $lineTotal = Money::of($product->price_minor, $product->currency)->multiply($line['quantity']);

                $order->items()->create([
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'unit_price_minor' => $product->price_minor,
                    'quantity' => $line['quantity'],
                    'line_total_minor' => $lineTotal->minor,
                ]);
            }

            return $order->load('items', 'payment');
        });
    }

    public function cancel(Order $order): Order
    {
        if (! $order->status->canTransitionTo(OrderStatus::Cancelled)) {
            throw InvalidOrderTransitionException::between($order->status, OrderStatus::Cancelled);
        }

        $order->update([
            'status' => OrderStatus::Cancelled,
            'cancelled_at' => now(),
        ]);

        return $order->refresh()->load('items', 'payment');
    }
}
