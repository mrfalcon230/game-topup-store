<?php

namespace App\Http\Controllers\Web;

use App\Enums\Currency;
use App\Http\Controllers\Controller;
use App\Services\CurrencyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CurrencyController extends Controller
{
    public function update(Request $request, CurrencyService $currencies): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', Rule::enum(Currency::class)],
        ]);

        $currency = Currency::from($validated['code']);

        if (! $currencies->isEnabled($currency)) {
            return back()->withErrors(['currency' => 'العملة دي مش متاحة في المتجر دلوقتي.']);
        }

        $currencies->setCurrent($currency);

        return back();
    }
}
