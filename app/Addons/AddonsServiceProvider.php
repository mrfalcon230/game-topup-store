<?php

namespace App\Addons;

use App\Addons\Http\InjectAddonHtml;
use App\Events\OrderFulfilled;
use App\Events\OrderPaid;
use App\Models\User;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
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

        if ($this->app->runningInConsole()) {
            $this->commands([Console\DiscoverAddonsCommand::class]);
        }
        $this->app->alias(AddonManager::class, 'addons');
    }

    public function boot(): void
    {
        // One name for "may change what is installed", so the day roles and
        // permissions land the rule changes here and nowhere else.
        Gate::define('manage-addons', fn (User $user): bool => $user->isAdmin());

        // The sidebar is built from admin.menu, so the screen gets its link
        // without the layout being edited. Registered on the bare registry so
        // this costs nothing on a request that never builds the menu.
        $this->app->make(AddonManager::class)->registry()->on(Hooks::ADMIN_MENU, function (array $groups): array {
            $groups[__('admin.nav.group_system')][] = ['admin.addons.index', __('admin.nav.addons'), 'M10 3h4v2a2 2 0 0 0 4 0V3h4v4h2a2 2 0 0 1 0 4h-2v4h-4v2a2 2 0 0 1-4 0v-2h-4v-4H5a2 2 0 0 1 0-4h2V3z'];

            return $groups;
        }, 20);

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
