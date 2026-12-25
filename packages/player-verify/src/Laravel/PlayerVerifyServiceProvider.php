<?php

declare(strict_types=1);

namespace PlayerVerify\Laravel;

use Illuminate\Support\ServiceProvider;
use PlayerVerify\Contracts\PlayerIdVerifier;
use PlayerVerify\Factory;

final class PlayerVerifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../../config/player-verify.php', 'player-verify');

        $this->app->singleton(PlayerIdVerifier::class, function ($app) {
            return Factory::make(
                (array) $app['config']->get('player-verify', []),
                new LaravelCache($app['cache']->store())
            );
        });

        $this->app->alias(PlayerIdVerifier::class, 'player-verify');
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__ . '/../../config/player-verify.php' => config_path('player-verify.php'),
        ], 'player-verify-config');
    }
}
