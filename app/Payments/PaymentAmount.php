<?php

namespace App\Payments;

use App\Enums\Currency;
use App\Exceptions\InvalidPaymentEventException;

/**
 * Reads an amount out of a gateway payload without ever guessing.
 *
 * A gateway is free to send the sum as a JSON number, a string or a decimal in
 * major units, and it is free to send nothing at all. Casting with `(int)`
 * would turn "50000.90" into 50000 and a missing field into 0, which is how a
 * one-piaster payment settles a five-hundred-pound order. So each shape is
 * read strictly and anything that is not a whole number comes back null.
 */
final class PaymentAmount
{
    /**
     * The currency a gateway named in its payload. Absent returns null, and the
     * amount is then read with two decimals — which is why a gateway that
     * charges a three-decimal currency has to name it. Present but unknown is
     * refused outright: a typo'd or unsupported code would otherwise be priced
     * with two decimals and settle a 50 KWD order for 5 KWD.
     */
    public static function currency(mixed $code): ?Currency
    {
        $raw = is_string($code) ? strtoupper(trim($code)) : '';

        if ($raw === '') {
            return null;
        }

        $currency = Currency::tryFrom($raw);

        if ($currency === null) {
            throw InvalidPaymentEventException::unknownCurrency($raw);
        }

        return $currency;
    }

    /** An amount already in minor units (piasters, cents). */
    public static function minor(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_float($value)) {
            return floor($value) === $value ? (int) $value : null;
        }

        if (is_string($value)) {
            $trimmed = trim($value);

            return preg_match('/^-?\d+$/', $trimmed) === 1 ? (int) $trimmed : null;
        }

        return null;
    }

    /**
     * An amount in major units ("250.00" pounds) that has to land on a whole
     * minor unit. A third decimal is not rounded away; it is refused.
     *
     * The multiplier is the currency's own exponent, not a hardcoded 100: the
     * Gulf dinars carry three decimals, so 1.234 KWD is 1234 fils, and reading
     * it as 123 would make every one of those payments fail the amount check
     * after the money was taken.
     */
    public static function fromDecimal(mixed $value, ?Currency $currency = null): ?int
    {
        $factor = 10 ** ($currency?->exponent() ?? 2);

        if (is_int($value)) {
            return (int) ($value * $factor);
        }

        if (! is_float($value) && ! is_string($value)) {
            return null;
        }

        if (! is_numeric(is_string($value) ? trim($value) : $value)) {
            return null;
        }

        $minor = round(((float) $value) * $factor, 6);

        return floor($minor) === $minor ? (int) $minor : null;
    }
}
