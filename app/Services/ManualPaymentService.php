<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\ReceiptStatus;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\PaymentReceipt;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Transfers that a person checks by hand. The order waits in
 * `awaiting_review` until someone looks at the receipt: nothing here ever
 * marks money as received on its own.
 */
class ManualPaymentService
{
    public function __construct(private readonly PaymentService $payments) {}

    /**
     * Stores the receipt the shopper uploaded and puts the order in the review
     * queue. A rejected order can upload again — that is the whole point of
     * showing the reason.
     */
    public function submit(Order $order, PaymentMethod $method, UploadedFile $file, ?string $reference): PaymentReceipt
    {
        if (! in_array($order->status, [OrderStatus::Pending, OrderStatus::AwaitingReview, OrderStatus::Rejected], true)) {
            throw ValidationException::withMessages([
                'receipt' => __('pages.checkout.receipt_required'),
            ]);
        }

        $path = $file->store('receipts/'.$order->id, 'public');

        return DB::transaction(function () use ($order, $method, $path, $file, $reference): PaymentReceipt {
            $receipt = $order->receipts()->create([
                'payment_method_id' => $method->id,
                'method_name' => $method->name,
                'reference' => $reference,
                'path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'amount_minor' => $order->total_minor,
                'currency' => $order->currency,
                'status' => ReceiptStatus::Pending,
            ]);

            $order->update(['status' => OrderStatus::AwaitingReview]);

            return $receipt;
        });
    }

    /** A person checked the receipt: the order is paid from here on. */
    public function approve(PaymentReceipt $receipt, User $admin): void
    {
        DB::transaction(function () use ($receipt, $admin): void {
            $receipt->update([
                'status' => ReceiptStatus::Approved,
                'rejection_reason' => null,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ]);
        });

        $this->payments->markPaid($receipt->order);
    }

    /** The transfer did not happen, or the receipt does not match: say why. */
    public function reject(PaymentReceipt $receipt, User $admin, string $reason): void
    {
        DB::transaction(function () use ($receipt, $admin, $reason): void {
            $receipt->update([
                'status' => ReceiptStatus::Rejected,
                'rejection_reason' => $reason,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ]);

            $order = $receipt->order;

            if ($order->status === OrderStatus::AwaitingReview) {
                $order->update(['status' => OrderStatus::Rejected]);
            }
        });
    }
}
