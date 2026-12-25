<?php

/**
 * Counts Arabic text that is written straight into a Blade file.
 *
 * Anything that reaches the page through __() or @lang() is translated and does
 * not count. Anything else is a string an English visitor would see in Arabic.
 *
 *   php scripts/scan-hardcoded-ar.php            # summary + the worst files
 *   php scripts/scan-hardcoded-ar.php --list     # every hit, file:line
 *
 * Exit code 1 when anything is found, so CI can refuse the build.
 */
$root = dirname(__DIR__);
$paths = array_merge(
    glob($root.'/resources/views/*.blade.php') ?: [],
    glob($root.'/resources/views/*/*.blade.php') ?: [],
    glob($root.'/resources/views/*/*/*.blade.php') ?: [],
    glob($root.'/resources/views/*/*/*/*.blade.php') ?: [],
);

$arabic = '/[\x{0600}-\x{06FF}]/u';
$total = 0;
$files = [];

foreach ($paths as $path) {
    $lines = file($path) ?: [];
    $hits = [];

    foreach ($lines as $number => $line) {
        // A Blade comment is not output; neither is a PHP block we do not render.
        if (str_contains($line, '{{--')) {
            continue;
        }

        // Drop the parts that are already translated.
        $clean = preg_replace('/__\([^)]*\)/u', '', $line) ?? $line;
        $clean = preg_replace('/@lang\([^)]*\)/u', '', $clean) ?? $clean;
        // The seeded demo data and the Arabic validation messages are language
        // files of their own; this scan is about templates.
        if (! preg_match($arabic, $clean)) {
            continue;
        }

        $hits[] = ($number + 1).': '.trim($line);
    }

    if ($hits !== []) {
        $files[str_replace($root.'/', '', $path)] = $hits;
        $total += count($hits);
    }
}

$list = in_array('--list', $argv, true);

foreach ($files as $file => $hits) {
    printf("%4d  %s\n", count($hits), $file);

    if ($list) {
        foreach ($hits as $hit) {
            echo '        '.$hit."\n";
        }
    }
}

printf("\n%d hardcoded Arabic line(s) in %d file(s).\n", $total, count($files));

exit($total === 0 ? 0 : 1);
