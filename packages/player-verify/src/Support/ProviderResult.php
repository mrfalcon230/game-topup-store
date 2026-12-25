<?php

declare(strict_types=1);

namespace PlayerVerify\Support;

/** Small factory so every provider returns the same shape. */
final class ProviderResult
{
    public static function success(string $nickname, ?string $region, array $meta = []): array
    {
        return [
            'code' => 'SUCCESS',
            'nickname' => $nickname,
            'region' => $region !== null && $region !== '' ? strtoupper($region) : null,
            'message' => 'Game account found.',
            'meta' => $meta,
        ];
    }

    public static function fail(string $code, string $message, array $meta = []): array
    {
        return [
            'code' => $code,
            'nickname' => null,
            'region' => null,
            'message' => $message,
            'meta' => $meta,
        ];
    }

    /** Provider answered, but with an empty/placeholder name: never a success. */
    public static function empty(string $nickname, array $meta = []): array
    {
        return self::fail('NOT_FOUND', 'The provider returned an empty or placeholder nickname.', $meta + [
            'raw_nickname' => $nickname,
        ]);
    }
}
