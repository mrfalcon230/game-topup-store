<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\ProductCodeStatus;
use App\Events\OrderFulfilled;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\InvalidOrderTransitionException;
use App\Jobs\SendOrderWebhook;
use App\Mail\OrderDeliveredMail;
use App\Models\AdminAlert;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCode;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Turns a paid order into delivered codes. Codes are claimed with a locking
 * read so two workers can never hand the same code to two orders.
 */
class FulfillmentService
{
    public function fulfill(Order $order): Order
    {
        if (! $order->status->canTransitionTo(OrderStatus::Fulfilled)) {
            throw InvalidOrderTransitionException::between($order->status, OrderStatus::Fulfilled);
        }

        DB::transaction(function () use ($order): void {
            foreach ($order->items()->with('product')->get() as $item) {
                // Codes reserved when the order was created are already this
                // order's; anything left is claimed now (manual/admin orders).
                $codes = ProductCode::query()
                    ->where('order_item_id', $item->id)
                    ->where('status', ProductCodeStatus::Reserved)
                    ->lockForUpdate()
                    ->get();

                if ($codes->count() < $item->quantity) {
                    $codes = ProductCode::query()
                        ->where('product_id', $item->product_id)
                        ->where('status', ProductCodeStatus::Available)
                        ->lockForUpdate()
                        ->limit($item->quantity)
                        ->get();
                }

                if ($codes->count() < $item->quantity) {
                    throw InsufficientStockException::forProduct(
                        $item->product_name,
                        $item->quantity,
                        $codes->count(),
                    );
                }

                ProductCode::query()->whereIn('id', $codes->pluck('id'))->update([
                    'status' => ProductCodeStatus::Sold,
                    'order_item_id' => $item->id,
                    'sold_at' => now(),
                ]);
            }

            $order->update([
                'status' => OrderStatus::Fulfilled,
                'fulfilled_at' => now(),
            ]);
        });

        OrderFulfilled::dispatch($order->refresh());

        SendOrderWebhook::dispatch($order->refresh());

        $this->notifyCustomer($order);
        $this->warnAboutLowStock($order);

        return $order;
    }

    private function notifyCustomer(Order $order): void
    {
        $email = $order->user?->email;

        if ($email === null) {
            return;
        }

        try {
            Mail::to($email)->queue(new OrderDeliveredMail($order->refresh()));
        } catch (Throwable $e) {
            // The order is delivered either way; the mail can be resent.
            report($e);
        }
    }

    private function warnAboutLowStock(Order $order): void
    {
        $threshold = (int) Setting::get('low_stock_threshold', '5');

        foreach ($order->items as $item) {
            $product = Product::query()->find($item->product_id);

            if ($product === null) {
                continue;
            }

            $remaining = $product->codes()->where('status', ProductCodeStatus::Available)->count();

            if ($remaining <= $threshold) {
                app(AlertService::class)->raise(
                    AdminAlert::TYPE_LOW_STOCK,
                    'المخزون قرّب يخلص: '.$product->name,
                    'فضل '.$remaining.' كود متاح.',
                    ['product_id' => $product->id, 'remaining' => $remaining],
                );
            }
        }
    }
}
