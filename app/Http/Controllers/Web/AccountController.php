<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\CurrencyService;
use App\Services\WalletService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly CurrencyService $currencies,
    ) {}

    public function show(Request $request): View
    {
        $user = $request->user();

        return view('store.account', [
            'user' => $user,
            'orders' => $user->orders()->with('items')->latest()->paginate(10),
            'balance' => $this->wallets->balance($user),
            'wallet' => $this->wallets->for($user),
            'transactions' => $this->wallets->for($user)->transactions()->latest('id')->limit(5)->get(),
        ]);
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
