<?php

namespace App\Providers;

use App\Installer\Installer;
use Illuminate\Support\ServiceProvider;

/**
 * Keeps a fresh copy of the project able to answer a page at all: the session
 * cookie needs an APP_KEY, and the writable folders a zip usually loses have to
 * exist before the first request is logged.
 *
 * Everything here is a no-op once the store is installed.
 */
class InstallerServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (! Installer::available()) {
            return;
        }

        Installer::ensureStorage();
        Installer::bootstrapKey();

        // .env.example ships with SESSION_SECURE_COOKIE=true for the container
        // path, where TLS ends in front of the app. Someone installing on a
        // plain http host would lose the session cookie on the first click and
        // see "419 | Page Expired" on every form, so the installer talks to the
        // browser it is actually being used from. Step three writes the right
        // value into .env and this no longer runs.
        $https = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443'
            || (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';

        if (! $https) {
            config(['session.secure' => false]);
        }
    }
}
