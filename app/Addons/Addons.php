<?php

namespace App\Addons;

use Illuminate\Support\Facades\Facade;

/**
 * Short name for the hook registry, for the places in the store that fire a
 * hook: Addons::apply('product.price', $price, ['product' => $product]).
 *
 * @method static mixed apply(string $hook, mixed $value, array<string, mixed> $context = [])
 * @method static string render(string $hook, array<string, mixed> $context = [])
 * @method static HookRegistry hooks()
 * @method static HookRegistry registry()
 *
 * @see AddonManager
 */
class Addons extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return AddonManager::class;
    }
}
