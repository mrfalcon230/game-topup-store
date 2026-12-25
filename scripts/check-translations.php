<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Lang;

/**
 * Every key the code asks for has to exist, in both languages, or the screen
 * shows the key itself. This walks the source for __('…') and fails on any key
 * the language files do not resolve, and on any file in lang/ without .php.
 *
 *   php scripts/check-translations.php
 */
$root = dirname(__DIR__);

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

/** @var array<int, array{0: string, 1: string}> $uses */
$uses = [];
$trees = ['app', 'resources/views', 'routes', 'database', 'config'];

foreach ($trees as $tree) {
    $base = $root.'/'.$tree;

    if (! is_dir($base)) {
        continue;
    }

    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));

    foreach ($iterator as $file) {
        if (! $file->isFile() || ! preg_match('/\.(php|blade\.php)$/', $file->getFilename())) {
            continue;
        }

        $source = (string) file_get_contents($file->getPathname());

        if (preg_match_all("/__\(\s*'([^']+)'/", $source, $m) === false) {
            continue;
        }

        foreach ($m[1] as $key) {
            // A key built at run time (pages.static.{$page}.title) cannot be
            // checked here; its shape is checked by the tests that render it.
            // A prefix glued to a variable (__('admin.notifications.type_' . $t))
            // is resolved at run time; only the prefix reaches this regex.
            if (str_contains($key, '$') || str_contains($key, '{') || str_ends_with($key, '_') || str_ends_with($key, '.')) {
                continue;
            }

            $uses[] = [$key, str_replace($root.'/', '', $file->getPathname())];
        }
    }
}

$missing = [];

foreach ($uses as [$key, $where]) {
    foreach (['ar', 'en'] as $locale) {
        if (! Lang::has($key, $locale, false)) {
            $missing[$locale][$key] = $where;
        }
    }
}

$stray = [];

$langIterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/lang', FilesystemIterator::SKIP_DOTS));

foreach ($langIterator as $file) {
    if ($file->isFile() && ! str_ends_with($file->getFilename(), '.php')) {
        $stray[] = str_replace($root.'/', '', $file->getPathname());
    }
}

$failures = 0;

foreach ($missing as $locale => $keys) {
    ksort($keys);

    foreach ($keys as $key => $where) {
        fwrite(STDERR, "missing [$locale] $key  ($where)\n");
        $failures++;
    }
}

foreach ($stray as $path) {
    fwrite(STDERR, "language file without .php: $path\n");
    $failures++;
}

$checked = count(array_unique(array_column($uses, 0)));

if ($failures > 0) {
    fwrite(STDERR, "\n$failures problem(s) across $checked key(s).\n");
    exit(1);
}

echo "translations ok: $checked key(s) resolve in ar and en; lang/ has no extensionless files.\n";
