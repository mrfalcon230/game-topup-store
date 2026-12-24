<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\PaymentService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class OrderController extends Controller
{
    public function index(): View
    {
        return view('admin.orders.index', [
            'orders' => Order::query()->with('user')->latest()->paginate(15),
        ]);
    }

    public function show(Order $order): View
    {
        return view('admin.orders.show', [
            'order' => $order->load(['items.codes', 'payment', 'user']),
        ]);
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
}
