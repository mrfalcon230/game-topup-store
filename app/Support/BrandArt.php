<?php

namespace App\Support;

/**
 * The official card art each platform is sold with.
 *
 * The files are the brand's own artwork (sources in public/img/brands/cards/
 * SOURCES.txt), committed with the code so a deploy needs no extra step. Wide
 * art fills a 4:3 frame; square art sits inside it, because cropping a square
 * logo into 4:3 would cut the mark.
 */
class BrandArt
{
    /** @var array<string, string> platform => file, and how it fits the frame */
    private const ART = [
        'PlayStation' => ['playstation.png', 'cover'],
        'Xbox' => ['xbox.png', 'cover'],
        'Google Play' => ['google-play.png', 'cover'],
        'Apple' => ['apple.png', 'cover'],
        'Nintendo' => ['nintendo.png', 'cover'],
        'Steam' => ['steam.png', 'contain'],
        'Roblox' => ['roblox.png', 'contain'],
        'Spotify' => ['spotify.png', 'contain'],
        'Netflix' => ['netflix.png', 'contain'],
        'Valorant' => ['valorant.png', 'contain'],
    ];

    public static function url(?string $platform): ?string
    {
        $file = self::ART[$platform ?? ''] [0] ?? null;

        return $file === null ? null : '/img/brands/cards/'.$file;
    }

    public static function fit(?string $platform): string
    {
        return self::ART[$platform ?? ''] [1] ?? 'cover';
    }

    public static function isDark(?string $platform): bool
    {
        return self::fit($platform) === 'contain';
    }
}
