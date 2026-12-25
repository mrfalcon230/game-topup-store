<?php

namespace Addons\ExampleBadge;

use App\Addons\AddonProvider;
use App\Addons\HookRegistry;
use App\Addons\Hooks;

/**
 * A worked example: one badge, two hooks.
 *
 * product.price decides whether the product is on offer and hands the card a
 * badge to print. storefront.head ships the two rules of CSS that badge needs.
 * Switch the addon off and both hooks go quiet - the card prints no badge and
 * the page carries no extra style.
 */
class Provider extends AddonProvider
{
    public function register(HookRegistry $hooks): void
    {
        $hooks->on(Hooks::PRODUCT_PRICE, [$this, 'price'], Hooks::DEFAULT_PRIORITY);

        // Late: the stylesheet should be the last thing in the head, after the
        // store's own so the badge can override a colour if it has to.
        $hooks->on(Hooks::STOREFRONT_HEAD, [$this, 'head'], Hooks::LATE);

        // A theme override is CSS text, printed after the theme file.
        $hooks->on(Hooks::THEME_TOKENS, [$this, 'tokens'], Hooks::DEFAULT_PRIORITY);
    }

    /**
     * @param  array<string, mixed>  $price
     * @return array<string, mixed>
     */
    public function price(array $price): array
    {
        $compareAt = (int) ($price['compare_at_minor'] ?? 0);
        $minor = (int) ($price['minor'] ?? 0);

        if ($compareAt > 0 && $compareAt > $minor) {
            $price['badge'] = 'Sale';
            $price['badge_html'] = '<span class="addon-badge">Sale</span>';
        }

        return $price;
    }

    /**
     * @param  array<int, string>  $head
     * @return array<int, string>
     */
    public function head(array $head): array
    {
        $head[] = '<style>.addon-badge{display:inline-block;margin-inline-start:.4rem;padding:.1rem .45rem;border-radius:.35rem;background:var(--addon-badge-bg,#16a34a);color:#fff;font-size:.7rem;font-weight:700}</style>';

        return $head;
    }

    /**
     * The badge colour as a theme token, so a theme can move it without the
     * addon being edited.
     */
    public function tokens(string $css): string
    {
        return $css."\n:root{--addon-badge-bg:#16a34a}";
    }
}
