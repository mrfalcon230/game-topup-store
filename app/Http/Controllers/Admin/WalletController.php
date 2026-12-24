<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Currency;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\CurrencyService;
use App\Services\WalletService;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Store credit, from the owner's side: see who holds what, and move money in
 * or out with a written reason that stays on the customer's statement.
 */
class WalletController extends Controller
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly CurrencyService $currencies,
    ) {}

    public function index(Request $request): View
    {
        $search = trim($request->string('q')->toString());

        $users = User::query()
            ->when($search !== '', fn ($query) => $query->where(
                fn ($inner) => $inner->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%"),
            ))
            ->with('wallet')
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('admin.wallets', [
            'users' => $users,
            'search' => $search,
            'transactions' => WalletTransaction::query()
                ->with('wallet.user')
                ->latest('id')
                ->limit(25)
                ->get(),
            'base' => $this->currencies->base(),
        ]);
    }

    public function adjust(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'direction' => ['required', 'in:add,subtract'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        $amount = Money::of(
            (int) round((float) $validated['amount'] * (10 ** $this->currencies->base()->exponent())),
            $this->currencies->base(),
        );

        try {
            if ($validated['direction'] === 'add') {
                $this->wallets->deposit($user, $amount, $validated['reason']);
            } else {
                $this->wallets->withdraw($user, $amount, $validated['reason']);
            }
        } catch (ValidationException $e) {
            return back()->with('error', $e->validator->errors()->first());
        }

        $verb = $validated['direction'] === 'add' ? 'اتضاف' : 'اتخصم';

        return back()->with('status', "{$verb} للعميل {$user->name} بمبلغ ".number_format((float) $validated['amount'], 2).' '.$this->currencies->base()->symbol().'.');
    }
}
