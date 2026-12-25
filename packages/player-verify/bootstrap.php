<?php

declare(strict_types=1);

/**
 * Autoloader for running this package without Composer
 * (handy on shared hosting: copy the folder and require this file).
 *
 *   require __DIR__ . '/bootstrap.php';
 *   $verifier = PlayerVerify\Factory::make([...]);
 */
spl_autoload_register(static function (string $class): void {
    $prefix = 'PlayerVerify\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $path = __DIR__ . '/src/' . str_replace('\\', '/', $relative) . '.php';

    if (is_file($path)) {
        require $path;
    }
});
