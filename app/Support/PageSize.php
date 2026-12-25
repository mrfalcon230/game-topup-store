<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The one place a list endpoint decides how many rows to return.
 *
 * A cast alone would let `per_page=abc` or `per_page=-5` reach the database as
 * a broken LIMIT and answer 500; a bad value is the client's mistake, so it is
 * refused with 422 and a message that says what is allowed.
 */
final class PageSize
{
    public static function for(Request $request, int $default = 15, int $max = 50): int
    {
        $raw = $request->query('per_page');

        if ($raw === null || $raw === '') {
            return $default;
        }

        if (is_array($raw) || ! preg_match('/^\d+$/', (string) $raw)) {
            throw ValidationException::withMessages([
                'per_page' => 'per_page لازم يكون رقم صحيح.',
            ]);
        }

        $value = (int) $raw;

        if ($value < 1 || $value > $max) {
            throw ValidationException::withMessages([
                'per_page' => "per_page لازم يكون بين 1 و {$max}.",
            ]);
        }

        return $value;
    }
}
