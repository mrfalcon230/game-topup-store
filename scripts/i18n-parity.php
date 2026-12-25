<?php

/**
 * Compares every translated language against the Arabic source.
 *
 * A language goes live as soon as its folder exists, so a key that only the
 * Arabic file has shows Arabic to a visitor reading Russian. A placeholder that
 * went missing drops a value — an order number, a gateway name — out of the
 * sentence without anyone noticing. And an Arabic sentence left in a Russian
 * file reads as a bug on the page.
 *
 *   php scripts/i18n-parity.php          # one line per language, then the gaps
 *   php scripts/i18n-parity.php --list   # every gap, key by key
 *
 * Exit code 1 when anything is off, so CI can refuse the build.
 */
$root = dirname(__DIR__);
$source = 'ar';

$list = in_array('--list', $argv, true);

function flatten(array $lines, string $prefix = ''): array
{
    $flat = [];

    foreach ($lines as $key => $value) {
        $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;

        if (is_array($value)) {
            $flat += flatten($value, $path);

            continue;
        }

        $flat[$path] = (string) $value;
    }

    return $flat;
}

function placeholders(string $line): array
{
    preg_match_all('/:([a-z_]+)/', $line, $m);
    $tokens = $m[1];
    sort($tokens);

    return $tokens;
}

$dirs = glob($root.'/lang/*', GLOB_ONLYDIR) ?: [];
$codes = array_map('basename', $dirs);
sort($codes);

if (! in_array($source, $codes, true)) {
    fwrite(STDERR, "lang/$source is missing.\n");
    exit(1);
}

$files = array_map('basename', glob($root.'/lang/'.$source.'/*.php') ?: []);
sort($files);

$problems = 0;
$report = [];

foreach ($codes as $code) {
    $gaps = [];

    foreach ($files as $file) {
        $sourcePath = $root.'/lang/'.$source.'/'.$file;
        $targetPath = $root.'/lang/'.$code.'/'.$file;

        $base = flatten(require $sourcePath);

        if (! is_file($targetPath)) {
            $gaps[] = "missing file $file";

            continue;
        }

        $target = flatten(require $targetPath);

        foreach (array_diff(array_keys($base), array_keys($target)) as $key) {
            $gaps[] = "$file: $key not translated";
        }

        foreach (array_diff(array_keys($target), array_keys($base)) as $key) {
            $gaps[] = "$file: $key does not exist in $source";
        }

        foreach ($base as $key => $line) {
            if (! isset($target[$key])) {
                continue;
            }

            if (placeholders($line) !== placeholders($target[$key])) {
                $gaps[] = "$file: $key placeholders differ";
            }

            // Urdu and Persian are written in the same script as Arabic, so a
            // plain character check would flag every one of their sentences.
            // What matters there is a value that is still the Arabic sentence.
            $hasArabic = (bool) preg_match('/[\x{0600}-\x{06FF}]/u', $target[$key]);

            // A separator is punctuation, so it is the same in languages that
            // share the comma, and that is not an untranslated sentence.
            $sameWordIsFine = str_ends_with($key, 'list_separator') || str_contains($key, 'partials.region_');

            if ($code !== $source && $hasArabic && ! $sameWordIsFine) {
                if ($target[$key] === $line) {
                    $gaps[] = "$file: $key is still the Arabic sentence";
                } elseif (! in_array($code, ['ur', 'fa'], true)) {
                    $gaps[] = "$file: $key has Arabic in a file of another script";
                }
            }

            if ($target[$key] === '') {
                $gaps[] = "$file: $key is empty";
            }
        }
    }

    $count = count($gaps);
    $problems += $count;
    $report[$code] = [$count, $gaps];
}

foreach ($report as $code => [$count, $gaps]) {
    printf("%-8s %s\n", $code, $count === 0 ? 'ok' : $count.' gap(s)');
}

if ($problems > 0) {
    foreach ($report as $code => [$count, $gaps]) {
        if ($count === 0) {
            continue;
        }

        echo "\n$code\n";

        foreach ($list ? $gaps : array_slice($gaps, 0, 10) as $gap) {
            echo "  $gap\n";
        }

        if (! $list && $count > 10) {
            echo '  … and '.($count - 10)." more (--list shows every one)\n";
        }
    }

    echo "\n$problems gap(s) across ".count($codes)." language(s).\n";
    exit(1);
}

echo "\nAll ".count($codes).' languages match '.$source.' — '.count($files)." file(s) each.\n";
