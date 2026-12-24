<?php

namespace App\Http\Controllers\Web;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Payments\PaymentGatewayManager;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\WalletService;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CheckoutController extends Controller
{
    public function __construct(
        private readonly OrderService $orders,
        private readonly PaymentService $payments,
        private readonly WalletService $wallets,
    ) {}

    public function show(PaymentGatewayManager $gateways): View
    {
        return view('store.checkout', ['gateways' => $gateways->available()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'items' => ['required', 'json'],
            'discount_code' => ['nullable', 'string', 'max:40'],
            'use_wallet' => ['nullable', 'boolean'],
        ]);

        $lines = json_decode($validated['items'], true);

        if (! is_array($lines) || $lines === []) {
            return back()->withErrors(['items' => 'السلة فاضية.'])->withInput();
        }

        // The cart arrives as JSON from the browser, so every line is checked
        // like any other input: a quantity of -1 or "abc" must be refused with a
        // message, never reach the stock query as a broken LIMIT.
        /** @var array<int, array{product_id: int, quantity: int}> $lines */
        $lines = validator(
            ['items' => $lines],
            [
                'items' => ['required', 'array', 'min:1', 'max:20'],
                'items.*.product_id' => ['required', 'integer', 'distinct', 'exists:products,id'],
                'items.*.quantity' => ['required', 'integer', 'min:1', 'max:10'],
            ],
        )->validate()['items'];

        $available = app(PaymentGatewayManager::class)->available();
        $gateway = $request->string('gateway')->toString();

        if ($gateway === '' || ! array_key_exists($gateway, $available)) {
            $gateway = (string) array_key_first($available);
        }

        if ($gateway === '') {
            return back()->withErrors(['items' => 'مفيش بوابة دفع متاحة. اضبط بوابات الدفع من لوحة التحكم.'])->withInput();
        }

        try {
            $order = DB::transaction(function () use ($lines, $request, $validated): Order {
                $order = $this->orders->create($request->user(), $lines, $validated['discount_code'] ?? null);

                if ($request->boolean('use_wallet')) {
                    // Store credit covers as much of the bill as it can; the rest
                    // goes to the gateway.
                    $due = Money::of($order->total_minor, $order->currency);
                    $covered = $this->wallets->charge($request->user(), $order, $due);

                    $order->forceFill([
                        'wallet_paid_minor' => $covered->minor,
                        'total_minor' => $due->minor - $covered->minor,
                    ])->save();
                }

                return $order;
            });
        } catch (DomainException $e) {
            // A rule refused the sale — the last code went to someone else, the
            // coupon is spent, the line is gone. The shopper gets the reason on
            // the form, with the cart still there, not a blank error page.
            return back()->withErrors(['items' => $e->getMessage()])->withInput();
        }

        if ($order->total_minor === 0) {
            // The wallet paid for everything, so there is nothing to send to a
            // gateway — settle it and queue delivery.
            $this->payments->markPaid($order);
        } else {
            $this->payments->startCheckout($order, $gateway);
        }

        return redirect()
            ->route('orders.show', $order)
            ->with('status', 'تم إنشاء الطلب. أكمل الدفع لتوصيل الكود.');
    }
}
