<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\DiscountCode;
use App\Models\Product;
use App\Services\CurrencyService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Coupons, from the owner's side. The rules a coupon carries are enforced at
 * checkout by DiscountService; this screen is where those rules are set.
 */
class DiscountCodeController extends Controller
{
    public function __construct(private readonly CurrencyService $currencies) {}

    public function index(): View
    {
        return view('admin.coupons', [
            'codes' => DiscountCode::query()->latest('id')->paginate(20),
            'base' => $this->currencies->base(),
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            'products' => Product::query()->orderBy('name')->limit(300)->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateCoupon($request);

        DiscountCode::query()->create($validated + [
            'currency' => $validated['type'] === DiscountCode::TYPE_FIXED ? $this->currencies->base()->value : null,
            'used_count' => 0,
        ]);

        return back()->with('status', 'الكوبون اتعمل.');
    }

    public function update(Request $request, DiscountCode $coupon): RedirectResponse
    {
        $validated = $this->validateCoupon($request, $coupon);

        $coupon->update($validated + [
            'currency' => $validated['type'] === DiscountCode::TYPE_FIXED ? $this->currencies->base()->value : null,
        ]);

        return back()->with('status', 'الكوبون اتعدّل.');
    }

    public function toggle(DiscountCode $coupon): RedirectResponse
    {
        $coupon->update(['is_active' => ! $coupon->is_active]);

        return back()->with('status', $coupon->is_active ? 'الكوبون اتفعّل.' : 'الكوبون اتوقف.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateCoupon(Request $request, ?DiscountCode $coupon = null): array
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', Rule::unique('discount_codes', 'code')->ignore($coupon?->id)],
            'type' => ['required', 'in:percent,fixed'],
            'scope' => ['nullable', 'in:all,category,product'],
            'scope_id' => ['nullable', 'integer', 'min:1'],
            'value' => ['required', 'numeric', 'gt:0'],
            'min_subtotal' => ['nullable', 'numeric', 'min:0'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'per_customer_limit' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if ($validated['type'] === DiscountCode::TYPE_PERCENT && (float) $validated['value'] > 100) {
            throw ValidationException::withMessages([
                'value' => 'النسبة لازم تكون من ١ لـ١٠٠.',
            ]);
        }

        $exponent = $this->currencies->base()->exponent();

        return [
            'code' => $validated['code'],
            'type' => $validated['type'],
            'scope' => $validated['scope'] ?? DiscountCode::SCOPE_ALL,
            'scope_id' => ($validated['scope'] ?? DiscountCode::SCOPE_ALL) === DiscountCode::SCOPE_ALL
                ? null
                : ($validated['scope_id'] ?? null),
            'value' => $validated['type'] === DiscountCode::TYPE_PERCENT
                ? (int) round((float) $validated['value'])
                : (int) round((float) $validated['value'] * (10 ** $exponent)),
            'min_subtotal_minor' => isset($validated['min_subtotal'])
                ? (int) round((float) $validated['min_subtotal'] * (10 ** $exponent))
                : null,
            'usage_limit' => $validated['usage_limit'] ?? null,
            'per_customer_limit' => $validated['per_customer_limit'] ?? 1,
            'starts_at' => $validated['starts_at'] ?? null,
            'ends_at' => $validated['ends_at'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ];
    }
}
