<?php

namespace App\Support;

/**
 * The icon set the admin panel draws with.
 *
 * Names are stored in the database (categories.icon), never the SVG itself, so
 * an icon can be restyled without a migration. The paths are Lucide's, inline:
 * no icon font, no CDN, no extra request.
 */
class Ui
{
    public const ICONS = ['box', 'package', 'bag', 'gamepad', 'gift', 'card', 'wallet', 'phone', 'tv',
        'music', 'headphones', 'star', 'tag', 'layers', 'zap', 'crown', 'trophy', 'globe', 'wifi',
        'chart', 'users', 'spark', 'grid', 'receipt', 'settings', 'search', 'bell', 'menu', 'chevron',
        'plus', 'download', 'refresh', 'up', 'down', 'alert', 'inbox', 'eye', 'more', 'logout', 'check', 'filter'];

    public const ICON_LABELS = ['box' => 'صندوق', 'package' => 'باكدج', 'bag' => 'شنطة', 'gamepad' => 'ذراع تحكم',
        'gift' => 'هدية', 'card' => 'بطاقة', 'wallet' => 'محفظة', 'phone' => 'موبايل', 'tv' => 'شاشة',
        'music' => 'موسيقى', 'headphones' => 'هيدفون', 'star' => 'نجمة', 'tag' => 'تاج', 'layers' => 'طبقات',
        'zap' => 'برق', 'crown' => 'تاج ملكي', 'trophy' => 'كأس', 'globe' => 'كرة أرضية', 'wifi' => 'واي فاي',
        'chart' => 'رسم', 'users' => 'عملاء', 'spark' => 'بريق', 'grid' => 'شبكة', 'receipt' => 'فاتورة'];

    private const PATHS = [
        'box' => '<path d="M21 8l-9-5-9 5v8l9 5 9-5V8z"/><path d="M3 8l9 5 9-5M12 13v8"/>',
        'package' => '<path d="M21 8l-9-5-9 5v8l9 5 9-5V8z"/><path d="M3 8l9 5 9-5M12 13v8"/>',
        'wallet' => '<path d="M19 7V5a2 2 0 0 0-2-2H5a2 2 0 0 0 0 4h14a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5"/><path d="M16 12h.01"/>',
        'chart' => '<path d="M3 3v18h18"/><path d="M7 15l4-5 3 3 4-6"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/>',
        'spark' => '<path d="M12 2l1.9 5.6L19.5 9.5 13.9 11.4 12 17l-1.9-5.6L4.5 9.5l5.6-1.9z"/>',
        'grid' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        'receipt' => '<path d="M5 3h14v18l-3-2-2 2-2-2-2 2-2-2-3 2V3z"/><path d="M9 8h6M9 12h6"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-2.82 1.18V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.6 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9"/>',
        'search' => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/>',
        'bell' => '<path d="M18 8a6 6 0 1 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/>',
        'menu' => '<path d="M3 6h18M3 12h18M3 18h18"/>',
        'chevron' => '<path d="M6 9l6 6 6-6"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'download' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="M7 10l5 5 5-5M12 15V3"/>',
        'refresh' => '<path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/>',
        'up' => '<path d="M12 19V5M6 11l6-6 6 6"/>',
        'down' => '<path d="M12 5v14M6 13l6 6 6-6"/>',
        'alert' => '<circle cx="12" cy="12" r="9"/><path d="M12 8v4M12 16h.01"/>',
        'inbox' => '<path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.45 5.11L2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/>',
        'eye' => '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/>',
        'more' => '<circle cx="12" cy="5" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="12" cy="19" r="1"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5M21 12H9"/>',
        'check' => '<path d="M20 6L9 17l-5-5"/>',
        'filter' => '<path d="M3 5h18M7 12h10M11 19h2"/>',
        'gamepad' => '<path d="M6 11h4M8 9v4"/><circle cx="16" cy="11" r="1"/><rect x="2" y="6" width="20" height="12" rx="5"/>',
        'gift' => '<rect x="3" y="8" width="18" height="13" rx="2"/><path d="M3 12h18M12 8v13"/>',
        'card' => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/>',
        'phone' => '<rect x="6" y="2" width="12" height="20" rx="2"/><path d="M11 18h2"/>',
        'tv' => '<rect x="2" y="7" width="20" height="13" rx="2"/><path d="M8 3l4 4 4-4"/>',
        'music' => '<circle cx="7" cy="18" r="3"/><circle cx="18" cy="16" r="3"/><path d="M10 18V6l11-2v12"/>',
        'headphones' => '<path d="M4 14v-2a8 8 0 0 1 16 0v2"/><rect x="2" y="14" width="5" height="7" rx="2"/><rect x="17" y="14" width="5" height="7" rx="2"/>',
        'star' => '<path d="M12 3l2.9 6 6.6.9-4.8 4.6 1.2 6.5L12 18l-5.9 3 1.2-6.5L2.5 9.9 9.1 9z"/>',
        'tag' => '<path d="M20.6 13.4L12 22 2 12V2h10l8.6 8.6a2 2 0 0 1 0 2.8z"/><circle cx="7" cy="7" r="1.2"/>',
        'layers' => '<path d="M12 2l9 5-9 5-9-5 9-5z"/><path d="M3 12l9 5 9-5M3 17l9 5 9-5"/>',
        'bag' => '<path d="M6 2l-3 5v13a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V7l-3-5z"/><path d="M3 7h18M16 11a4 4 0 0 1-8 0"/>',
        'zap' => '<path d="M13 2L3 14h7l-1 8 11-13h-7l1-7z"/>',
        'crown' => '<path d="M2 18h20l-2-10-5 4-3-7-3 7-5-4z"/>',
        'trophy' => '<path d="M8 21h8M12 17v4"/><path d="M7 4h10v5a5 5 0 0 1-10 0z"/>',
        'globe' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a15 15 0 0 1 0 18 15 15 0 0 1 0-18z"/>',
        'wifi' => '<path d="M5 12.5a10 10 0 0 1 14 0M8.5 16a5 5 0 0 1 7 0"/><circle cx="12" cy="19" r="1"/>',
    ];

    /** 12 → «١٢»: a number that sits inside an Arabic sentence. */
    /**
     * Digits in the script the page is written in. An English page showing
     * «١٣٪» reads as a fault, not as a number, so the Arabic-Indic digits are
     * for the languages that use them and Latin digits for everything else.
     */
    public static function num(int|string $value): string
    {
        $digits = (string) $value;

        if (! self::usesArabicDigits()) {
            return $digits;
        }

        return str_replace(
            ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
            ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'],
            $digits,
        );
    }

    public static function usesArabicDigits(): bool
    {
        return in_array(app()->getLocale(), ['ar', 'fa', 'ur'], true);
    }

    public static function icon(string $name, int $size = 20, string $class = 'ico'): string
    {
        $path = self::PATHS[$name] ?? self::PATHS['box'];

        return '<svg class="'.$class.'" width="'.$size.'" height="'.$size.'" viewBox="0 0 24 24" fill="none" '
            .'stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" '
            .'aria-hidden="true">'.$path.'</svg>';
    }
}
