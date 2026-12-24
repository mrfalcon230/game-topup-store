<?php

namespace App\Payments;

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
     */
    public static function fromDecimal(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value * 100;
        }

        if (! is_float($value) && ! is_string($value)) {
            return null;
        }

        if (! is_numeric(is_string($value) ? trim($value) : $value)) {
            return null;
        }

        $minor = round(((float) $value) * 100, 6);

        return floor($minor) === $minor ? (int) $minor : null;
    }
}
