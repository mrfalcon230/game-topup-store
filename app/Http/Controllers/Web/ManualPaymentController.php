<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Services\ManualPaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The receipt a shopper uploads after transferring the money themselves. */
class ManualPaymentController extends Controller
{
    public function store(Request $request, Order $order, ManualPaymentService $manual): RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->id, 403);

        $validated = $request->validate([
            'payment_method_id' => ['required', 'integer', 'exists:payment_methods,id'],
            'receipt' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:4096'],
            'reference' => ['nullable', 'string', 'max:60'],
        ]);

        $method = PaymentMethod::query()->active()->find($validated['payment_method_id']);

        if ($method === null) {
            return back()->withErrors(['payment_method_id' => __('pages.checkout.no_manual_methods')]);
        }

        $manual->submit($order, $method, $request->file('receipt'), $validated['reference'] ?? null);

        return back()->with('status', __('pages.checkout.receipt_sent'));
    }
}
