<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\OrderService;
use App\Services\PaymentService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CheckoutController extends Controller
{
    public function __construct(
        private readonly OrderService $orders,
        private readonly PaymentService $payments,
    ) {}

    public function show(): View
    {
        return view('store.checkout');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'items' => ['required', 'json'],
        ]);

        /** @var array<int, array{product_id: int, quantity: int}> $lines */
        $lines = json_decode($validated['items'], true);

        if (! is_array($lines) || $lines === []) {
            return back()->withErrors(['items' => 'السلة فاضية.'])->withInput();
        }

        $order = DB::transaction(function () use ($lines, $request): Order {
            $order = $this->orders->create($request->user(), $lines);
            $this->payments->startCheckout($order);

            return $order;
        });

        return redirect()
            ->route('orders.show', $order)
            ->with('status', 'تم إنشاء الطلب. أكمل الدفع لتوصيل الكود.');
    }
}
