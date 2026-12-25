<?php

namespace App\Http\Controllers\Web;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Services\OrderService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class OrderController extends Controller
{
    public function show(Order $order): View
    {
        $this->authorize('view', $order);

        return view('store.order', [
            'order' => $order->load(['items.codes', 'payment', 'receipts.reviewer']),
            'manualMethods' => PaymentMethod::query()->active()->get(),
        ]);
    }

    /**
     * A customer cancelling their own order before it is paid.
     *
     * Only while it is still pending: once the money is in, cancelling is a
     * refund decision and belongs to the seller. The cancel releases the codes
     * the order was holding, so the stock goes back on the shelf the same
     * second instead of waiting for the scheduler.
     */
    public function cancel(Order $order, OrderService $orders): RedirectResponse
    {
        $this->authorize('view', $order);

        abort_unless($order->status === OrderStatus::Pending, 403);

        $orders->cancel($order);

        return redirect()
            ->route('orders.show', $order)
            ->with('status', 'اتلغى الأوردر، والأكواد رجعت للمخزون.');
    }
}
