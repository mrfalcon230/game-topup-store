<?php

namespace App\Services;

use App\Models\DiscountCode;
use App\Models\DiscountRedemption;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Checks a coupon against every rule it carries — window, global and per
 * customer usage, minimum cart, excluded products — and turns it into an
 * amount. Called inside the order transaction with the coupon row locked, so
 * two shoppers cannot both spend the last use of a limited code.
 */
class DiscountService
{
    public function __construct(private readonly CurrencyService $currencies) {}

    /**
     * @param  array<int, array{product_id: int, line_total: Money}>  $lines
     * @return array{code: DiscountCode|null, amount: Money}
     */
    public function resolve(?string $code, User $user, Money $subtotal, array $lines): array
    {
        $none = Money::of(0, $subtotal->currency);

        if ($code === null || trim($code) === '') {
            return ['code' => null, 'amount' => $none];
        }

        $discount = DiscountCode::query()
            ->where('code', mb_strtoupper(trim($code)))
            ->lockForUpdate()
            ->first();

        if ($discount === null) {
            throw $this->reject('كود الخصم غير موجود.');
        }

        if (! $discount->is_active) {
            throw $this->reject('كود الخصم موقوف.');
        }

        $now = now();

        if ($discount->starts_at !== null && $now->lt($discount->starts_at)) {
            throw $this->reject('لم يبدأ سريان كود الخصم بعد.');
        }

        if ($discount->ends_at !== null && $now->gt($discount->ends_at)) {
            throw $this->reject('انتهت صلاحية كود الخصم.');
        }

        if ($discount->usage_limit !== null && $discount->used_count >= $discount->usage_limit) {
            throw $this->reject('استُهلك عدد مرات استخدام كود الخصم.');
        }

        $usedByCustomer = DiscountRedemption::query()
            ->where('discount_code_id', $discount->id)
            ->where('user_id', $user->id)
            ->count();

        if ($discount->per_customer_limit !== null && $usedByCustomer >= $discount->per_customer_limit) {
            throw $this->reject('استخدمت هذا الكود من قبل.');
        }

        $eligible = $this->eligibleSubtotal($discount, $subtotal, $lines);

        if ($eligible->minor === 0) {
            throw $this->reject('كود الخصم لا ينطبق على المنتجات التي في سلتك.');
        }

        if ($discount->min_subtotal_minor !== null) {
            $minimum = $this->currencies->convert(
                Money::of($discount->min_subtotal_minor, $this->currencies->base()),
                $subtotal->currency,
            );

            if ($eligible->minor < $minimum->minor) {
                throw $this->reject('كود الخصم يتطلب شراء بحد أدنى.');
            }
        }

        return ['code' => $discount, 'amount' => $this->amountFor($discount, $eligible)];
    }

    /**
     * Record the use and keep the counter honest.
     */
    public function redeem(DiscountCode $code, User $user, Order $order, Money $amount): void
    {
        DB::transaction(function () use ($code, $user, $order, $amount): void {
            $code->increment('used_count');

            DiscountRedemption::query()->create([
                'discount_code_id' => $code->id,
                'user_id' => $user->id,
                'order_id' => $order->id,
                'amount_minor' => $amount->minor,
                'currency' => $amount->currency->value,
            ]);
        });
    }

    /**
     * @param  array<int, array{product_id: int, line_total: Money}>  $lines
     */
    private function eligibleSubtotal(DiscountCode $code, Money $subtotal, array $lines): Money
    {
        $excluded = $code->excludedProductIds();

        if ($code->scope === DiscountCode::SCOPE_ALL && $excluded === []) {
            return $subtotal;
        }

        // Which category each product in the cart belongs to, read once for the
        // whole cart instead of per line.
        $categories = $code->scope === DiscountCode::SCOPE_CATEGORY
            ? Product::query()
                ->whereIn('id', array_column($lines, 'product_id'))
                ->pluck('category_id', 'id')
                ->all()
            : [];

        $eligible = Money::of(0, $subtotal->currency);

        foreach ($lines as $line) {
            $productId = $line['product_id'];

            if (in_array($productId, $excluded, true)) {
                continue;
            }

            if ($code->scope === DiscountCode::SCOPE_PRODUCT && $productId !== $code->scope_id) {
                continue;
            }

            if ($code->scope === DiscountCode::SCOPE_CATEGORY && ($categories[$productId] ?? null) !== $code->scope_id) {
                continue;
            }

            $eligible = $eligible->add($line['line_total']);
        }

        return $eligible;
    }

    private function amountFor(DiscountCode $code, Money $eligible): Money
    {
        if ($code->isPercent()) {
            $percent = max(0, min(100, $code->value));
            $minor = (int) floor($eligible->minor * $percent / 100);

            return Money::of($minor, $eligible->currency);
        }

        $flat = $this->currencies->convert(
            Money::of($code->value, $code->currency ?? $this->currencies->base()),
            $eligible->currency,
        );

        return Money::of(min($flat->minor, $eligible->minor), $eligible->currency);
    }

    private function reject(string $message): ValidationException
    {
        return ValidationException::withMessages(['discount_code' => $message]);
    }
}
