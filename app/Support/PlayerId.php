<?php

namespace App\Support;

/**
 * The number a player is topped up by.
 *
 * Egyptian keyboards produce Arabic-Indic digits as readily as ASCII ones, and a buyer
 * who types their ID in Arabic-Indic digits means the same number. So the
 * digits are folded to Latin first, then everything that is not a digit is
 * refused — no spaces, no dashes, no letters. A wrong ID tops up a stranger's
 * account, and the money is gone.
 */
final class PlayerId
{
    /** Arabic-Indic and Persian digits, in order. */
    private const DIGITS = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ];

    public static function normalize(?string $raw): string
    {
        $value = trim((string) $raw);

        return strtr($value, self::DIGITS);
    }

    /**
     * @return string|null the reason it is refused, or null when it is fine
     */
    public static function problem(?string $raw, ?int $min = null, ?int $max = null): ?string
    {
        $value = self::normalize($raw);

        if ($value === '') {
            return 'اكتب رقم الـID.';
        }

        if (! ctype_digit($value)) {
            return 'الـID أرقام بس، من غير حروف أو مسافات.';
        }

        $length = strlen($value);

        if ($min !== null && $length < $min) {
            return 'الـID أقصر من '.$min.' رقم. اتأكد منه.';
        }

        if ($max !== null && $length > $max) {
            return 'الـID أطول من '.$max.' رقم. اتأكد منه.';
        }

        return null;
    }
}
