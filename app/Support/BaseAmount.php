<?php

namespace App\Support;

use App\Enums\Currency;
use App\Models\Order;
use App\Services\CurrencyService;

/**
 * An order total expressed in the store's base currency.
 *
 * Orders can be paid in any enabled currency, so adding their `total_minor`
 * columns together adds dinars to pounds. Every place that shows a sum (the
 * admin revenue cards, the customer's "total spent") goes through here first.
 */
final class BaseAmount
{
    public static function minor(Order $order): int
    {
        $base = app(CurrencyService::class)->base();

        if ($order->currency === $base) {
            return (int) $order->total_minor;
        }

        $rate = (float) $order->exchange_rate;

        if ($rate <= 0) {
            // No rate was stored on the order: report it at face value rather
            // than inventing a conversion. The number is still the same order,
            // and the alternative (dividing by zero) loses it entirely.
            return (int) $order->total_minor;
        }

        // Convert through major units: the rate is base units per one unit of
        // the order's currency, and the two currencies may not share a decimal
        // count (KWD has three, EGP two).
        $major = $order->total_minor / (10 ** $order->currency->exponent());

        return (int) round($major / $rate * (10 ** $base->exponent()));
    }

    public static function of(Order $order): Money
    {
        return Money::of(self::minor($order), app(CurrencyService::class)->base());
    }

    /**
     * A base-currency amount written the way the store writes money: no
     * decimals when the number is whole.
     */
    public static function format(int $minor): string
    {
        $currency = app(CurrencyService::class)->base();
        $places = $currency->exponent();
        $major = $minor / (10 ** $places);

        return $places === 2 && fmod($major, 1.0) === 0.0
            ? number_format($major, 0)
            : number_format($major, $places);
    }

    public static function currency(): Currency
    {
        return app(CurrencyService::class)->base();
    }
}
