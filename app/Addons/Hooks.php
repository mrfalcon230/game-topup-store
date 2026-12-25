<?php

namespace App\Addons;

/**
 * The extension points a addon may hang code on.
 *
 * Every point is a filter: it is called with a value and a small context array,
 * and each listener returns the value it wants the caller to see. A point with
 * no listener hands the value straight back, so the store never depends on an
 * addon being present.
 *
 * The list below is closed on purpose. A manifest that names a hook outside it
 * is rejected at install time, which turns a typo into an error on the upload
 * screen instead of a listener that silently never runs.
 */
final class Hooks
{
    public const PRODUCT_PRICE = 'product.price';

    public const CHECKOUT_BEFORE = 'checkout.before';

    public const CHECKOUT_AFTER = 'checkout.after';

    public const ORDER_PAID = 'order.paid';

    public const ORDER_FULFILLED = 'order.fulfilled';

    public const ADMIN_MENU = 'admin.menu';

    public const STOREFRONT_HEAD = 'storefront.head';

    public const STOREFRONT_FOOTER = 'storefront.footer';

    public const PAYMENT_GATEWAYS = 'payment.gateways';

    public const SUPPLIER_DRIVERS = 'supplier.drivers';

    public const THEME_TOKENS = 'theme.tokens';

    public const NOTIFICATION_CHANNELS = 'notification.channels';

    public const PRODUCT_TABS = 'product.tabs';

    /** Runs before the store's own listeners, for a point that wants the first word. */
    public const EARLY = 5;

    /** Runs after everything else, for a point that wants the last word. */
    public const LATE = 50;

    public const DEFAULT_PRIORITY = 10;

    /**
     * What every point hands to a listener, and what it expects back.
     *
     * `value` is what arrives, `context` is the read-only side data, and
     * `returns` is what the listener must return. Returning null means "leave
     * it as it is", which is the safe answer for a listener that only wants to
     * look.
     *
     * @return array<string, array{value: string, context: array<int, string>, returns: string, when: string}>
     */
    public static function contracts(): array
    {
        return [
            self::PRODUCT_PRICE => [
                'value' => 'array{minor:int, currency:string, compare_at_minor:?int, badge:?string}',
                'context' => ['product'],
                'returns' => 'the same array, changed',
                'when' => 'while a product card or a product page works out the price it prints',
            ],
            self::CHECKOUT_BEFORE => [
                'value' => 'array{items:array, subtotal_minor:int, currency:string, discount_minor:int}',
                'context' => ['request', 'user'],
                'returns' => 'the same array, changed',
                'when' => 'after the cart is priced and before an order row is written',
            ],
            self::CHECKOUT_AFTER => [
                'value' => 'App\\Models\\Order',
                'context' => ['request'],
                'returns' => 'the order',
                'when' => 'right after the order is stored and before the payment step',
            ],
            self::ORDER_PAID => [
                'value' => 'App\\Models\\Order',
                'context' => ['payment'],
                'returns' => 'the order',
                'when' => 'when a payment is confirmed, before fulfilment starts',
            ],
            self::ORDER_FULFILLED => [
                'value' => 'App\\Models\\Order',
                'context' => ['codes'],
                'returns' => 'the order',
                'when' => 'when the order is marked delivered',
            ],
            self::ADMIN_MENU => [
                'value' => 'array<int, array{title:string, items:array<int, array{route:string, label:string, icon?:string}>}>',
                'context' => ['user'],
                'returns' => 'the menu, with items added',
                'when' => 'while the admin sidebar is built',
            ],
            self::STOREFRONT_HEAD => [
                'value' => 'array<int, string> of HTML tags',
                'context' => ['request'],
                'returns' => 'the list, with markup appended',
                'when' => 'inside <head> of every storefront page',
            ],
            self::STOREFRONT_FOOTER => [
                'value' => 'array<int, string> of HTML tags',
                'context' => ['request'],
                'returns' => 'the list, with markup appended',
                'when' => 'just before </body> of every storefront page',
            ],
            self::PAYMENT_GATEWAYS => [
                'value' => 'array<string, string> of key => label',
                'context' => ['order'],
                'returns' => 'the list, with gateways added',
                'when' => 'while the checkout collects the payment methods it can offer',
            ],
            self::SUPPLIER_DRIVERS => [
                'value' => 'array<string, class-string> of key => driver class',
                'context' => [],
                'returns' => 'the list, with drivers added',
                'when' => 'while the supplier sync resolves a driver by name',
            ],
            self::THEME_TOKENS => [
                'value' => 'string of CSS rules',
                'context' => ['theme'],
                'returns' => 'the CSS with rules appended',
                'when' => 'after the theme file is linked and before </head>',
            ],
            self::NOTIFICATION_CHANNELS => [
                'value' => 'array<string, class-string> of key => channel class',
                'context' => ['order', 'event'],
                'returns' => 'the list, with channels added',
                'when' => 'while the notifier works out where a message can go',
            ],
            self::PRODUCT_TABS => [
                'value' => 'array<int, array{id:string, label:string, html:string}>',
                'context' => ['product'],
                'returns' => 'the tabs, with tabs added',
                'when' => 'while a product page builds its tab strip',
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function all(): array
    {
        return array_keys(self::contracts());
    }

    public static function exists(string $hook): bool
    {
        return array_key_exists($hook, self::contracts());
    }
}
