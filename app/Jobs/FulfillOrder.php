<?php

namespace App\Jobs;

use App\Models\Order;
use App\Services\FulfillmentService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Runs after the payment webhook. Queued so a slow or failing supplier cannot
 * hold the gateway's request open; retried because stock is often topped up
 * minutes later.
 */
class FulfillOrder implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 60, 300];

    public function __construct(public Order $order) {}

    public function handle(FulfillmentService $fulfillment): void
    {
        $fulfillment->fulfill($this->order->refresh());
    }

    public function failed(Throwable $exception): void
    {
        Log::error('Order fulfillment failed permanently', [
            'order' => $this->order->reference,
            'reason' => $exception->getMessage(),
        ]);
    }
}
