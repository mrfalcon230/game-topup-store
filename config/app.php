<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Application Name
    |--------------------------------------------------------------------------
    |
    | This value is the name of your application, which will be used when the
    | framework needs to place the application's name in a notification or
    | other UI elements where an application name needs to be displayed.
    |
    */

    'name' => env('APP_NAME', 'Laravel'),

    /*
     * The version this copy is. A shop owner checking whether an update landed
     * needs a number to compare, and the update script compares the same one.
     * Keep it in step with the first entry in CHANGELOG.md.
     */
    'version' => env('APP_VERSION', '1.0.0'),

    /*
     * Where a stranger sends a vulnerability report, and the page that tells
     * them how. Derived from APP_URL so security.txt and the policy page can
     * never point at a domain the shop no longer uses; SECURITY_CONTACT
     * overrides it when the address is on another mail host.
     */
    'security_contact' => env(
        'SECURITY_CONTACT',
        'security@'.parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST),
    ),

    /*
     * RFC 9116 wants an expiry a reader can trust to mean something. Computed
     * per request it was always "eleven months from now", so the file could
     * never look stale — the one thing the field exists to signal. This is a
     * fixed date: bump it when the policy changes.
     */
    'security_txt_expires' => env('SECURITY_TXT_EXPIRES', '2027-11-01T00:00:00Z'),

    /*
     * When the maintenance page should say the shop is back. Empty means "we
     * are not telling you a time", which is honest; a wrong time is not.
     */
    'maintenance_eta' => env('MAINTENANCE_ETA'),

    /*
    |--------------------------------------------------------------------------
    | Application Environment
    |--------------------------------------------------------------------------
    |
    | This value determines the "environment" your application is currently
    | running in. This may determine how you prefer to configure various
    | services the application utilizes. Set this in your ".env" file.
    |
    */

    'env' => env('APP_ENV', 'production'),

    /*
    |--------------------------------------------------------------------------
    | Application Debug Mode
    |--------------------------------------------------------------------------
    |
    | When your application is in debug mode, detailed error messages with
    | stack traces will be shown on every error that occurs within your
    | application. If disabled, a simple generic error page is shown.
    |
    */

    'debug' => (bool) env('APP_DEBUG', false),

    /*
    |--------------------------------------------------------------------------
    | Application URL
    |--------------------------------------------------------------------------
    |
    | This URL is used by the console to properly generate URLs when using
    | the Artisan command line tool. You should set this to the root of
    | the application so that it's available within Artisan commands.
    |
    */

    'url' => env('APP_URL', 'http://localhost'),

    /*
    |--------------------------------------------------------------------------
    | Trusted proxies
    |--------------------------------------------------------------------------
    |
    | Which addresses may set X-Forwarded-* and be believed. A load balancer or
    | ingress lives in a private range; '*' means every visitor can forge their
    | own IP (rate limits, logs) and the host in password-reset links. Set the
    | real range in TRUSTED_PROXIES.
    |
    */
    'trusted_proxies' => env('TRUSTED_PROXIES', '127.0.0.1'),

    // Who owns the seeded admin account, and the demo customer's address.
    'admin_email' => env('ADMIN_EMAIL', 'admin@example.com'),
    'admin_password' => env('ADMIN_PASSWORD'),
    'demo_customer_email' => env('DEMO_CUSTOMER_EMAIL', 'customer@example.com'),

    /*
    |--------------------------------------------------------------------------
    | Installer
    |--------------------------------------------------------------------------
    |
    | Set INSTALLER_ENABLED=true in .env to open /install again on a store that
    | is already installed. Deleting storage/app/installed.lock does the same
    | thing without touching this file. Neither is something the UI can do.
    |
    */

    'installer_enabled' => env('INSTALLER_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | Application Timezone
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default timezone for your application, which
    | will be used by the PHP date and date-time functions. The timezone
    | is set to "UTC" by default as it is suitable for most use cases.
    |
    */

    // A shop in Cairo runs on Cairo days: "today's sales" has to flip at
    // midnight in Cairo, not at 2am. Everything is still stored as UTC-free
    // local time, which is what the whole app already assumes.
    'timezone' => env('APP_TIMEZONE', 'Africa/Cairo'),

    /*
    |--------------------------------------------------------------------------
    | Application Locale Configuration
    |--------------------------------------------------------------------------
    |
    | The application locale determines the default locale that will be used
    | by Laravel's translation / localization methods. This option can be
    | set to any locale for which you plan to have translation strings.
    |
    */

    'locale' => env('APP_LOCALE', 'ar'),

    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),

    'faker_locale' => env('APP_FAKER_LOCALE', 'en_US'),

    /*
    |--------------------------------------------------------------------------
    | Encryption Key
    |--------------------------------------------------------------------------
    |
    | This key is utilized by Laravel's encryption services and should be set
    | to a random, 32 character string to ensure that all encrypted values
    | are secure. You should do this prior to deploying the application.
    |
    */

    'cipher' => 'AES-256-CBC',

    'key' => env('APP_KEY'),

    'previous_keys' => [
        ...array_filter(
            explode(',', (string) env('APP_PREVIOUS_KEYS', ''))
        ),
    ],

    /*
    |--------------------------------------------------------------------------
    | Maintenance Mode Driver
    |--------------------------------------------------------------------------
    |
    | These configuration options determine the driver used to determine and
    | manage Laravel's "maintenance mode" status. The "cache" driver will
    | allow maintenance mode to be controlled across multiple machines.
    |
    | Supported drivers: "file", "cache"
    |
    */

    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

];
