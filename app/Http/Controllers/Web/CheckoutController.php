<?php

namespace App\Http\Controllers\Web;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Payments\PaymentGatewayManager;
use App\Services\ManualPaymentService;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\WalletService;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CheckoutController extends Controller
{
    public function __construct(
        private readonly OrderService $orders,
        private readonly PaymentService $payments,
        private readonly WalletService $wallets,
        private readonly ManualPaymentService $manual,
    ) {}

    public function show(Request $request, PaymentGatewayManager $gateways, WalletService $wallets): View
    {
        // Store credit is only offered when there is some: a disabled checkbox
        // reading 0.00 ج.م is noise.
        // One token per checkout page, kept in the session rather than minted
        // in the template: a token that is fresh on every page load lets two
        // open tabs each buy the same cart.
        if ($request->session()->get('checkout_consumed') === $request->session()->get('checkout_token')) {
            $request->session()->forget('checkout_token');
        }

        $checkoutToken = $request->session()->get('checkout_token')
            ?? tap((string) Str::uuid(), fn (string $token) => $request->session()->put('checkout_token', $token));

        return view('store.checkout', [
            'checkoutToken' => $checkoutToken,
            'gateways' => $gateways->available(),
            'walletBalance' => $wallets->balance($request->user()),
            'manualMethods' => PaymentMethod::query()->active()->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'items' => ['required', 'json'],
            'discount_code' => ['nullable', 'string', 'max:40'],
            // Required: without it two tabs (or two submits) each create an
            // order for the same cart. The page always sends one.
            'checkout_key' => ['required', 'string', 'max:64'],
            'use_wallet' => ['nullable', 'boolean'],
            // A hand-checked transfer: the shopper picks a wallet or bank
            // account and uploads the receipt with the order.
            'payment_method_id' => ['nullable', 'integer', 'exists:payment_methods,id'],
        ]);

        $manualMethod = isset($validated['payment_method_id']) && $validated['payment_method_id'] !== null
            ? PaymentMethod::query()->active()->find($validated['payment_method_id'])
            : null;

        if ($manualMethod !== null) {
            $request->validate([
                'receipt' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:4096'],
                'reference' => ['nullable', 'string', 'max:60'],
            ], [
                'receipt.required' => __('pages.checkout.receipt_required'),
            ]);
        }

        $lines = json_decode($validated['items'], true);

        if (! is_array($lines) || $lines === []) {
            return back()->withErrors(['items' => 'السلة فارغة.'])->withInput();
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
                // Only the player-ID products need one, and the service checks
                // the digits and the length per product. Here it only has to be
                // a string short enough to store.
                'items.*.player_id' => ['nullable', 'string', 'max:32'],
            ],
        )->validate()['items'];

        $available = app(PaymentGatewayManager::class)->available();
        $gateway = $request->string('gateway')->toString();

        if ($gateway === '' || ! array_key_exists($gateway, $available)) {
            $gateway = (string) array_key_first($available);
        }

        if ($gateway === '' && $manualMethod === null) {
            return back()->withErrors(['items' => 'لا توجد بوابة دفع متاحة. اضبط بوابات الدفع من لوحة التحكم.'])->withInput();
        }

        // A double click, a back button or a resubmit sends the same token
        // twice. The first submit owns the order; the second lands on it
        // instead of charging the wallet again.
        $checkoutKey = $validated['checkout_key'] ?? null;

        // The session token is what stops a *second tab*: it carries the same
        // token as the first, and once that token has bought something the
        // order is done. Without this, two open checkouts made two orders and
        // held two codes.
        $sessionToken = $request->session()->get('checkout_token');

        // The session token is what identifies this checkout, not the value in
        // the form: two tabs of the same cart post different keys, and letting
        // each one through is exactly the duplicate order this prevents. The
        // posted key is only a fallback for a page loaded before the token.
        if ($sessionToken !== null) {
            $checkoutKey = $sessionToken;
        }

        if ($sessionToken !== null && $request->session()->get('checkout_consumed') === $sessionToken) {
            return back()->withErrors(['items' => 'تم إنشاء هذا الطلب بالفعل. إن كنت تحتاج طلبًا آخر، فافتح صفحة الدفع من جديد.'])->withInput();
        }

        if ($checkoutKey !== null) {
            $existing = Order::query()
                ->where('user_id', $request->user()->id)
                ->where('checkout_key', $checkoutKey)
                ->first();

            if ($existing !== null) {
                return redirect()->route('orders.show', $existing);
            }
        }

        try {
            $order = DB::transaction(function () use ($lines, $request, $validated, $checkoutKey): Order {
                $order = $this->orders->create($request->user(), $lines, $validated['discount_code'] ?? null);
                $order->forceFill(['checkout_key' => $checkoutKey])->save();

                if ($request->boolean('use_wallet')) {
                    // Store credit covers as much of the bill as it can; the rest
                    // goes to the gateway.
                    $due = Money::of($order->total_minor, $order->currency);
                    $covered = $this->wallets->charge($request->user(), $order, $due);

                    // Two conversions rounded independently can leave a
                    // negative remainder, which would turn a fully paid order
                    // into a refund owed by the shop.
                    $order->forceFill([
                        'wallet_paid_minor' => $covered->minor,
                        'total_minor' => max(0, $due->minor - $covered->minor),
                    ])->save();
                }

                return $order;
            });
        } catch (UniqueConstraintViolationException $e) {
            // Two submits of the same token raced past the check above. The
            // second one lost the unique index, so it lands on the order the
            // winner created instead of showing a 500.
            $existing = Order::query()
                ->where('user_id', $request->user()->id)
                ->where('checkout_key', $checkoutKey)
                ->first();

            if ($existing !== null) {
                return redirect()->route('orders.show', $existing);
            }

            throw $e;
        } catch (QueryException $e) {
            // SQLite allows one writer at a time. A burst of checkouts that
            // outlives the busy timeout lands here: the shopper gets a sentence
            // and their cart, not a 500 page.
            if (str_contains($e->getMessage(), 'database is locked')) {
                // A double click can also land here when the second submit
                // loses the lock fight instead of the unique index. The order
                // the first click created is the right answer for both.
                $existing = $checkoutKey === null ? null : Order::query()
                    ->where('user_id', $request->user()->id)
                    ->where('checkout_key', $checkoutKey)
                    ->first();

                if ($existing !== null) {
                    return redirect()->route('orders.show', $existing);
                }

                return back()->withErrors([
                    'items' => 'المتجر مشغول الآن لكثرة الطلبات. أعد المحاولة بعد لحظة.',
                ])->withInput();
            }

            throw $e;
        } catch (DomainException $e) {
            // A rule refused the sale — the last code went to someone else, the
            // coupon is spent, the line is gone. The shopper gets the reason on
            // the form, with the cart still there, not a blank error page.
            return back()->withErrors(['items' => $e->getMessage()])->withInput();
        }

        // The token has bought its order. A second tab still holding it gets
        // «الطلب ده اتعمل خلاص» instead of a duplicate charge.
        if ($sessionToken !== null) {
            $request->session()->put('checkout_consumed', $sessionToken);
        }

        if ($order->total_minor === 0) {
            // The wallet paid for everything, so there is nothing to send to a
            // gateway — settle it and queue delivery.
            $this->payments->markPaid($order);
        } elseif ($manualMethod !== null) {
            // Nothing is paid yet: the order waits for a person to look at the
            // receipt, and the shopper is told exactly that.
            $this->manual->submit($order, $manualMethod, $request->file('receipt'), $request->input('reference'));

            return redirect()
                ->route('orders.show', $order)
                ->with('status', __('pages.checkout.receipt_sent'));
        } else {
            $this->payments->startCheckout($order, $gateway);
        }

        return redirect()
            ->route('orders.show', $order)
            ->with('status', 'تم إنشاء الطلب. أكمل الدفع لتوصيل الكود.');
    }
}
