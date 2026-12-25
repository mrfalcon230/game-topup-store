<?php

namespace App\Support;

use App\Exceptions\MissingExchangeRateException;

use App\Enums\Currency;
use App\Models\Product;
use App\Services\CurrencyService;

/**
 * One product priced in every currency the store sells in.
 *
 * Both the public storefront and the partner catalog read prices from here, so
 * a customer and a reseller always see the same number. The "was" price is
 * converted from the same stored value, and the discount is derived from the
 * two amounts on every read, and no percentage is ever stored or written down.
 */
final class PriceList
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function for(Product $product, ?Currency $base = null): array
    {
        $currencies = app(CurrencyService::class);
        $base ??= $product->currency ?? $currencies->base();

        $prices = [];

        foreach ($currencies->enabledRates() as $row) {
            $target = $row->code;

            try {
                $amount = $currencies->convert(Money::of($product->price_minor, $base), $target);
            } catch (MissingExchangeRateException) {
                // A currency row was removed while products are still priced in
                // it. One missing rate must not take the whole catalogue down:
                // that currency is left out of the price list, and the payment
                // path still refuses to charge it.
                continue;
            }
            $places = $target->exponent();

            $compareAt = $product->compare_at_price_minor !== null
                ? $currencies->convert(Money::of($product->compare_at_price_minor, $base), $target)
                : null;

            $prices[] = [
                'currency' => $target->value,
                'amount_minor' => $amount->minor,
                'decimals' => $places,
                'formatted' => self::format($amount->minor, $target),
                'compare_at_price_minor' => $compareAt?->minor,
                'compare_at_price_formatted' => $compareAt !== null ? self::format($compareAt->minor, $target) : null,
                'discount_percent' => self::discountPercent($compareAt?->minor, $amount->minor),
            ];
        }

        return $prices;
    }

    /**
     * The amount alone, with the currency's own number of decimals and no
     * symbol. KWD and BHD have three, so nothing may assume two.
     */
    public static function amount(int $minor, Currency $currency): string
    {
        $places = $currency->exponent();

        return number_format($minor / (10 ** $places), $places, '.', '');
    }

    /**
     * A price as a person reads it: the amount, then the currency symbol.
     */
    public static function format(int $minor, Currency $currency): string
    {
        return self::amount($minor, $currency).' '.$currency->symbol();
    }

    /**
     * The discount percentage, derived. Null when there is no compare-at price,
     * or when it is not actually higher than the price being charged.
     */
    public static function discountPercent(?int $compareAtMinor, int $amountMinor): ?int
    {
        if ($compareAtMinor === null || $compareAtMinor <= $amountMinor || $compareAtMinor <= 0) {
            return null;
        }

        return (int) round(($compareAtMinor - $amountMinor) / $compareAtMinor * 100);
    }
}
