<?php

namespace App\Http\Controllers\Web;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\CurrencyService;
use App\Services\WalletService;
use App\Support\BaseAmount;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

class AccountController extends Controller
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly CurrencyService $currencies,
    ) {}

    public function show(Request $request): View
    {
        $user = $request->user();

        // Codes ship with the order, so the list can show them without a query
        // per row.
        $orders = $user->orders()->with(['items.codes'])->latest()->paginate(8);

        // "Total spent" only counts orders that actually took money, and every
        // total is converted to the store's base currency first: adding a
        // dinar order to a pound order would print a number that means
        // nothing.
        $spent = $user->orders()
            ->whereIn('status', [OrderStatus::Paid, OrderStatus::Fulfilled])
            ->get(['total_minor', 'currency', 'exchange_rate'])
            ->sum(fn (Order $order): int => BaseAmount::minor($order));

        return view('store.account', [
            'user' => $user,
            'orders' => $orders,
            'spent' => Money::of((int) $spent, BaseAmount::currency()),
            'lastOrder' => $user->orders()->latest()->first(),
            'balance' => $this->wallets->balance($user),
            'wallet' => $this->wallets->for($user),
            'transactions' => $this->wallets->for($user)->transactions()->latest('id')->limit(5)->get(),
        ]);
    }

    /**
     * A customer changing their own password. The current password is required
     * so a borrowed session cannot lock the owner out of their account.
     */
    public function updatePassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)],
        ], [], [
            'current_password' => 'الباسورد الحالي',
            'password' => 'الباسورد الجديد',
        ]);

        $request->user()->forceFill(['password' => $validated['password']])->save();

        // A new password means the old session id should not survive.
        $request->session()->regenerate();

        return back()->with('status', 'اتغيّر الباسورد. استخدم الباسورد الجديد في الدخول الجاي.');
    }

    public function wallet(Request $request): View
    {
        $user = $request->user();
        $wallet = $this->wallets->for($user);

        return view('store.wallet', [
            'user' => $user,
            'balance' => $this->wallets->balance($user),
            'transactions' => $wallet->transactions()->latest('id')->paginate(20),
        ]);
    }
}
