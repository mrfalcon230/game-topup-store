<?php

namespace Database\Seeders;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\FulfillmentService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Queue;

/**
 * Fills the storefront with a few orders in different states so the account,
 * tracking and admin screens have something real to show.
 */
class DemoOrdersSeeder extends Seeder
{
    public function run(): void
    {
        $customer = User::query()->where('role', UserRole::Customer)->orderBy('id')->firstOrFail();
        $products = Product::query()->where('is_active', true)->orderBy('id')->get();

        $makeOrder = function (array $lines, OrderStatus $status) use ($customer, $products): Order {
            $order = Order::create([
                'user_id' => $customer->id,
                'status' => $status,
                'currency' => $products->first()->currency,
                'subtotal_minor' => 0,
                'total_minor' => 0,
                'paid_at' => $status === OrderStatus::Pending ? null : now()->subHours(3),
            ]);

            $total = 0;

            foreach ($lines as [$index, $quantity]) {
                $product = $products[$index];
                $lineTotal = $product->price_minor * $quantity;
                $total += $lineTotal;

                $order->items()->create([
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'unit_price_minor' => $product->price_minor,
                    'quantity' => $quantity,
                    'line_total_minor' => $lineTotal,
                ]);
            }

            $order->update(['subtotal_minor' => $total, 'total_minor' => $total]);

            return $order;
        };

        $toBeDelivered = $makeOrder([[0, 2]], OrderStatus::Paid);
        $makeOrder([[1, 1], [3, 1]], OrderStatus::Paid);
        $makeOrder([[2, 1]], OrderStatus::Pending);

        // Deliver the first one for real, through the same service the queue
        // job uses, so its codes are actually claimed from inventory.
        //
        // The service also dispatches the webhook and fulfilment jobs. Seeding
        // must not need a queue broker: a fresh `migrate --seed` on a machine
        // with no Redis died here with "getaddrinfo for redis failed".
        $realQueue = Queue::getFacadeRoot();
        Queue::fake();
        app(FulfillmentService::class)->fulfill($toBeDelivered->refresh());
        Queue::swap($realQueue);

        $this->command?->info('Demo orders seeded for '.$customer->email);
    }
}
