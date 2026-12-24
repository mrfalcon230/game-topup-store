<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Currency;
use App\Http\Controllers\Controller;
use App\Models\CurrencyRate;
use App\Services\CurrencyService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CurrencyController extends Controller
{
    public function index(): View
    {
        return view('admin.currencies', [
            'rows' => CurrencyRate::query()->orderByDesc('is_base')->orderBy('code')->get(),
            'lastUpdated' => CurrencyRate::query()->max('rates_updated_at'),
        ]);
    }

    public function update(Request $request, string $code): RedirectResponse
    {
        $currency = Currency::from($code);

        $validated = $request->validate([
            'rate' => ['required', 'numeric', 'gt:0'],
            'enabled' => ['nullable', 'boolean'],
            'is_base' => ['nullable', 'boolean'],
            'margin_type' => ['nullable', 'in:none,percent,fixed'],
            'margin_value' => ['nullable', 'numeric', 'min:0', 'max:100000'],
        ]);

        DB::transaction(function () use ($currency, $validated, $request): void {
            $row = CurrencyRate::query()->firstOrNew(['code' => $currency->value]);

            if ($request->boolean('is_base') && ! $row->is_base) {
                // Re-express every rate against the new base so the numbers on
                // the storefront keep meaning the same thing.
                $factor = (float) ($row->rate ?: 1);

                foreach (CurrencyRate::query()->get() as $other) {
                    $other->forceFill(['rate' => (float) $other->rate / $factor, 'is_base' => false])->save();
                }

                $row->forceFill(['rate' => 1, 'is_base' => true, 'enabled' => true])->save();

                return;
            }

            $row->forceFill([
                'rate' => $validated['rate'],
                'enabled' => $request->boolean('enabled'),
                'margin_type' => $validated['margin_type'] ?? CurrencyRate::MARGIN_NONE,
                'margin_value' => $validated['margin_value'] ?? 0,
            ])->save();
        });

        // The storefront reads a cached rate table; the new margin has to land
        // on the next page load, not in five minutes.
        app(CurrencyService::class)->forgetRates();

        return back()->with('status', 'اتحفظت إعدادات '.$currency->value.'.');
    }

    public function refresh(CurrencyService $currencies): RedirectResponse
    {
        $result = $currencies->refresh();

        return back()->with($result['ok'] ? 'status' : 'error', $result['message']);
    }
}
