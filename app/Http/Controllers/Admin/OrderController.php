<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Exceptions\InvalidOrderTransitionException;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\OrderService;
use App\Services\PaymentService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        // The dashboard's search box and status chips land here, so this list
        // has to honour both: a chip that changes nothing is worse than no chip.
        $status = $request->string('status')->toString();
        $search = trim($request->string('q')->toString());

        $orders = Order::query()
            ->with('user')
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('reference', 'like', '%'.$search.'%')
                    ->orWhereHas('user', fn ($user) => $user
                        ->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%'));
            }))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $counts = Order::query()->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');

        return view('admin.orders.index', [
            'orders' => $orders,
            'status' => $status,
            'search' => $search,
            'counts' => $counts,
        ]);
    }

    public function show(Order $order): View
    {
        return view('admin.orders.show', [
            'order' => $order->load(['items.codes', 'payment', 'user']),
        ]);
    }

    /**
     * "Shipped": the balance really is on the account now.
     *
     * This is the only way a manual top-up reaches fulfilled, and it records
     * who did it and when — the customer's question "where is my balance?" has a name
     * and a timestamp behind it.
     */
    public function markShipped(Order $order): RedirectResponse
    {
        abort_unless($order->status->canTransitionTo(OrderStatus::Fulfilled), 403);

        $order->forceFill([
            'status' => OrderStatus::Fulfilled,
            'fulfilled_by' => auth()->id(),
            'fulfilled_at' => now(),
            'fulfilment_note' => 'اتشحن على حسابك.',
        ])->save();

        return redirect()->route('admin.orders.show', $order)
            ->with('status', 'تم تعليم الأوردر كمتسلّم.');
    }

    /**
     * "Failed": the supplier refused. The order goes back to processing with the
     * reason the customer can read, and the attempt stays on the record.
     */
    public function markFailed(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:200']]);

        $order->forceFill([
            'status' => OrderStatus::Processing,
            'fulfilment_note' => $data['note'],
        ])->save();

        return redirect()->route('admin.orders.show', $order)
            ->with('status', 'اتسجل سبب الفشل، والأوردر رجع قيد المعالجة.');
    }

    /**
     * A human looked at the player ID and is satisfied it is the right
     * account. Until this is pressed the order carries the red "unconfirmed"
     * badge, because an automatic check could not confirm it.
     */
    public function verifyPlayerId(Order $order, OrderItem $item): RedirectResponse
    {
        abort_unless($item->order_id === $order->id, 404);

        $item->forceFill([
            'player_id_verified' => true,
            'verified_at' => now(),
        ])->save();

        return redirect()->route('admin.orders.show', $order)
            ->with('status', 'تم تعليم الـID كمُراجَع.');
    }

    /**
     * Settles an order paid outside the gateway (bank transfer, cash, or a
     * manual correction) and hands it to the fulfillment queue.
     */
    public function confirm(Order $order, PaymentService $payments): RedirectResponse
    {
        $payments->markPaid($order);

        return redirect()->route('admin.orders.show', $order)->with('status', 'تم تأكيد الدفع، والتسليم في الطابور.');
    }

    /**
     * Cancels an order and gives its stock back.
     *
     * Without this the only way out of a stuck order was the scheduler, and a
     * seller watching a customer ask for a refund had nothing to press. The
     * service does the work: codes return to the shelf, the wallet is refunded,
     * and the transition is checked, so a cancelled order cannot be cancelled
     * twice.
     */
    public function cancel(Order $order, OrderService $orders): RedirectResponse
    {
        try {
            $orders->cancel($order);
        } catch (InvalidOrderTransitionException $e) {
            return redirect()->route('admin.orders.show', $order)->withErrors(['order' => $e->getMessage()]);
        }

        return redirect()->route('admin.orders.show', $order)->with('status', 'اتلغى الأوردر، والأكواد رجعت للمخزون.');
    }

    /**
     * Sends the money back. Only a paid or delivered order can be refunded, and
     * what happens to the codes depends on whether the customer saw them:
     * delivered codes are burned, undelivered ones return to stock.
     */
    public function refund(Order $order, OrderService $orders): RedirectResponse
    {
        try {
            $orders->refund($order);
        } catch (InvalidOrderTransitionException $e) {
            return redirect()->route('admin.orders.show', $order)->withErrors(['order' => $e->getMessage()]);
        }

        return redirect()->route('admin.orders.show', $order)->with('status', 'اتعمل استرجاع للأوردر. لو الدفع كان بكارت، رجّع المبلغ من بوابة الدفع.');
    }
}
