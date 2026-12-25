<?php

/**
 * Fails when a response announces the PHP version or the framework.
 *
 *   php scripts/check-headers.php http://localhost:8000
 *
 * Run against a live install; it is the only way to see the raw headers a
 * proxy or a php.ini adds after the application has finished.
 */
$url = $argv[1] ?? 'http://localhost:8000';
$headers = @get_headers($url, true);

if ($headers === false) {
    fwrite(STDERR, "could not reach {$url}\n");
    exit(2);
}

$leaks = [];

foreach (['X-Powered-By', 'Server'] as $name) {
    foreach ($headers as $key => $value) {
        if (strcasecmp((string) $key, $name) !== 0) {
            continue;
        }

        $joined = strtolower(implode(' ', (array) $value));

        if (str_contains($joined, 'php') || str_contains($joined, 'laravel')) {
            $leaks[] = $name.': '.implode(' ', (array) $value);
        }
    }
}

if ($leaks !== []) {
    echo "leaking:\n  ".implode("\n  ", $leaks)."\n";
    exit(1);
}

echo "no PHP or framework version in the response headers.\n";
exit(0);
