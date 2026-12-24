<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Console\Command;

/**
 * A pending order holds its codes so nobody else can buy them. If the shopper
 * never pays, that hold has to expire or the stock silently disappears.
 */
class ReleaseExpiredReservations extends Command
{
    protected $signature = 'orders:release-expired {--minutes=30 : How long a pending order may hold stock}';

    protected $description = 'Cancel unpaid orders past the reservation window and return their codes to stock';

    public function handle(OrderService $orders): int
    {
        $cutoff = now()->subMinutes((int) $this->option('minutes'));

        $expired = Order::query()
            ->where('status', OrderStatus::Pending)
            ->where('created_at', '<=', $cutoff)
            ->get();

        foreach ($expired as $order) {
            $orders->cancel($order);
        }

        $this->info("Released {$expired->count()} expired order(s).");

        return self::SUCCESS;
    }
}
