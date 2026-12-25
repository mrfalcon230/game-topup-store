<?php

namespace App\Jobs;

use App\Models\AdminAlert;
use App\Models\Order;
use App\Services\AlertService;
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

        // A paid order that never delivered a code is the one failure a human
        // has to act on, so it goes to the alert panel and the admins' inbox,
        // not only to a log line nobody reads.
        app(AlertService::class)->raise(
            AdminAlert::TYPE_FULFILLMENT_FAILED,
            'أوردر مدفوع فشل تنفيذه: '.$this->order->reference,
            'بعد '.$this->tries.' محاولات: '.$exception->getMessage(),
            ['order_id' => $this->order->id, 'reference' => $this->order->reference],
        );
    }
}
