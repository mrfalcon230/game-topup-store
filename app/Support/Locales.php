<?php

namespace App\Support;

/**
 * The languages the shop can speak: one folder in lang/, one entry here.
 *
 * A language exists because its files exist. Adding a folder is the whole
 * installation — no list to edit, no code to touch.
 */
final class Locales
{
    /** Native name and direction, for the language switch. */
    private const NAMES = [
        'ar' => 'العربية',
        'de' => 'Deutsch',
        'en' => 'English',
        'es' => 'Español',
        'fa' => 'فارسی',
        'fr' => 'Français',
        'hi' => 'हिन्दी',
        'id' => 'Bahasa Indonesia',
        'it' => 'Italiano',
        'ja' => '日本語',
        'ko' => '한국어',
        'ms' => 'Bahasa Melayu',
        'nl' => 'Nederlands',
        'pl' => 'Polski',
        'pt_BR' => 'Português (Brasil)',
        'ru' => 'Русский',
        'th' => 'ไทย',
        'tr' => 'Türkçe',
        'uk' => 'Українська',
        'ur' => 'اردو',
        'vi' => 'Tiếng Việt',
        'zh_CN' => '简体中文',
    ];

    private const RTL = ['ar', 'fa', 'ur', 'he'];

    /** @return list<string> */
    public static function codes(): array
    {
        $shipped = array_map(
            fn (string $path): string => basename($path),
            glob(lang_path('*'), GLOB_ONLYDIR) ?: [],
        );

        // Sorted by the order of the name table, so the list does not jump
        // around when a folder is added.
        $ordered = array_values(array_filter(array_keys(self::NAMES), fn (string $code): bool => in_array($code, $shipped, true)));

        foreach ($shipped as $code) {
            if (! in_array($code, $ordered, true)) {
                $ordered[] = $code;
            }
        }

        return $ordered;
    }

    public static function supported(string $code): bool
    {
        return in_array($code, self::codes(), true);
    }

    public static function name(string $code): string
    {
        return self::NAMES[$code] ?? strtoupper($code);
    }

    public static function isRtl(string $code): bool
    {
        return in_array($code, self::RTL, true);
    }
}
