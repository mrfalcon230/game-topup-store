<?php

/**
 * Counts Egyptian colloquial Arabic in the code, and says where it sits.
 *
 * The shop speaks Egyptian to its customers on purpose — that voice is the
 * storefront's. The panel is different: an admin screen and its messages are
 * written in Modern Standard Arabic so they read the same to every operator and translate
 * cleanly. This scan draws that line and refuses a build that crosses it.
 *
 *   php scripts/scan-colloquial-ar.php            # summary by area
 *   php scripts/scan-colloquial-ar.php --list     # every hit, file:line
 *   php scripts/scan-colloquial-ar.php --strict   # exit 1 while the panel is not fully standard Arabic
 *
 * The panel is being moved to standard Arabic screen by screen, so the scan reports by
 * default and only fails a build under --strict. Either way it prints the
 * count, so a delivery says out loud how much of the panel still speaks
 * Egyptian.
 */
$root = dirname(__DIR__);
$list = in_array('--list', $argv, true);
$strict = in_array('--strict', $argv, true);

/**
 * Words that mark a sentence as Egyptian dialect rather than standard Arabic. Matched as whole
 * tokens, never as substrings: the word for "project" is standard and merely starts
 * with the negation particle.
 */
$markers = [
    'مش', 'مفيش', 'مافيش', 'دلوقتي', 'دلوقت', 'عشان', 'علشان', 'كده', 'كدا', 'كدة',
    'اللي', 'حاجة', 'حاجه', 'بتاع', 'بتاعة', 'بتوع', 'خالص', 'لسه', 'لسا',
    'ازاي', 'إزاي', 'فين', 'ليه', 'عايز', 'عاوز', 'عايزة', 'عايزين', 'أوي', 'اوي',
    'شوية', 'شويه', 'برضه', 'فلوس', 'بفلوس', 'اتعمل', 'اتعملت', 'هيعمل', 'هتشتغل',
    'هيشتغل', 'هتبقى', 'هيبقى', 'مبقاش', 'بتعمل', 'بيعمل', 'بتشتغل', 'بيشتغل',
    'يسطا', 'ياعم', 'أهو', 'اهو', 'خلاص',
];

/** Paths whose Arabic must be standard. Everything else is the shop's own voice. */
$mustBeFusha = [
    'resources/views/admin/',
    'app/Http/Controllers/Admin/',
    'app/Http/Controllers/Api/V1/Admin/',
    'app/Models/TelegramSetting.php',
    'app/Services/TelegramService.php',
    'app/Jobs/SendTelegramMessage.php',
    'lang/ar/admin.php',
    'lang/en/admin.php',
];

$targets = array_merge(
    glob($root.'/resources/views/*.blade.php') ?: [],
    glob($root.'/resources/views/*/*.blade.php') ?: [],
    glob($root.'/resources/views/*/*/*.blade.php') ?: [],
    glob($root.'/resources/views/*/*/*/*.blade.php') ?: [],
    glob($root.'/app/Http/Controllers/*.php') ?: [],
    glob($root.'/app/Http/Controllers/*/*.php') ?: [],
    glob($root.'/app/Http/Controllers/*/*/*.php') ?: [],
    glob($root.'/app/Services/*.php') ?: [],
    glob($root.'/app/Jobs/*.php') ?: [],
    glob($root.'/app/Models/*.php') ?: [],
    glob($root.'/lang/ar/*.php') ?: [],
);

$arabic = '/[\x{0600}-\x{06FF}]/u';
$areas = ['فصحى' => 0, 'المتجر' => 0];
$files = [];

foreach (array_unique($targets) as $path) {
    $relative = str_replace($root.'/', '', $path);
    $fusha = false;

    foreach ($mustBeFusha as $prefix) {
        if (str_starts_with($relative, $prefix)) {
            $fusha = true;
            break;
        }
    }

    $hits = [];

    foreach (file($path) ?: [] as $number => $line) {
        if (! preg_match($arabic, $line)) {
            continue;
        }

        // Comments are for whoever maintains the file, not for the visitor.
        $trimmed = ltrim($line);
        if (str_starts_with($trimmed, '//') || str_starts_with($trimmed, '*') || str_starts_with($trimmed, '/*') || str_contains($line, '{{--')) {
            continue;
        }

        $tokens = preg_split('/[^\p{Arabic}]+/u', $line, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $found = array_values(array_intersect($tokens, $markers));

        if ($found === []) {
            continue;
        }

        $hits[] = ($number + 1).': '.implode('، ', array_unique($found));
    }

    if ($hits === []) {
        continue;
    }

    $key = $fusha ? 'فصحى' : 'المتجر';
    $files[$key][$relative] = $hits;
    $areas[$key] += count($hits);
}

foreach (['فصحى', 'المتجر'] as $area) {
    printf("%s: %d\n", $area, $areas[$area]);

    foreach ($files[$area] ?? [] as $file => $hits) {
        printf("  %4d  %s\n", count($hits), $file);

        if ($list) {
            foreach ($hits as $hit) {
                printf("        %s\n", $hit);
            }
        }
    }
}

if ($areas['فصحى'] > 0) {
    fwrite(STDERR, sprintf(
        "\n%d نص عامي في لوحة التحكم؛ اللوحة المفروض تكون فصحى.\n",
        $areas['فصحى'],
    ));

    exit($strict ? 1 : 0);
}

exit(0);
