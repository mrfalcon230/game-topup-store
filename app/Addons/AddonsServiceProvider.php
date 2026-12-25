<?php

namespace App\Addons;

use App\Addons\Http\InjectAddonHtml;
use App\Events\OrderFulfilled;
use App\Events\OrderPaid;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Wires the addon system into the store.
 *
 * Two of the hooks have an event behind them already, so they are connected
 * here and work with no change anywhere else: order.paid and order.fulfilled.
 * The rest are called from the screen that owns the value, which keeps an addon
 * from having to know how a page is built.
 */
class AddonsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AddonManager::class);
        $this->app->singleton(AddonInstaller::class);
        $this->app->alias(AddonManager::class, 'addons');
    }

    public function boot(): void
    {
        Event::listen(OrderPaid::class, function (OrderPaid $event): void {
            $this->app->make(AddonManager::class)->apply(Hooks::ORDER_PAID, $event->order);
        });

        Event::listen(OrderFulfilled::class, function (OrderFulfilled $event): void {
            $this->app->make(AddonManager::class)->apply(Hooks::ORDER_FULFILLED, $event->order);
        });

        if ($this->app->runningInConsole()) {
            return;
        }

        // Global, so it also sees a page the storefront cache served: an addon
        // switched off in the panel stops printing on the next request instead
        // of when the cached page expires.
        $this->app->make(HttpKernel::class)->pushMiddleware(InjectAddonHtml::class);
    }
}
