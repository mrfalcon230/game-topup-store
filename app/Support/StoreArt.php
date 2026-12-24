<?php

namespace App\Support;

/**
 * The store's own artwork.
 *
 * Every image here was rendered for this shop: no brand logos, no real card
 * numbers, no company marks. Card faces are blank on purpose — the name, the
 * price and the platform are HTML next to the picture, so a price change never
 * needs a new image and the text stays selectable and translatable.
 *
 * Two forms of each file: `<name>.webp` is the render on the light studio
 * background, `<name>-transparent.webp` is the RGBA cutout. The cutout is used
 * where the picture sits on a surface of our own choosing (hero, product
 * cards); the background version is used where the studio floor is the point
 * (category tiles).
 */
class StoreArt
{
    /**
     * Eight card renders in the order they cycle through the catalogue. The
     * sand card appears twice so the run of dark cards never gets long enough
     * to read as one dark block.
     *
     * @var array<int, string>
     */
    private const CARDS = [
        'product-card-01-emerald',
        'product-card-02-navy',
        'product-card-07-sand',
        'product-card-03-graphite',
        'product-card-04-oxblood',
        'product-card-05-plum',
        'product-card-06-teal',
        'product-card-08-slate',
    ];

    /**
     * Category tiles by the kind of thing the category sells. A platform we do
     * not list falls back to the cards tile, which is the shop's own subject.
     *
     * @var array<string, string>
     */
    private const CATEGORY_TILES = [
        'playstation' => 'category-02-games',
        'xbox' => 'category-02-games',
        'nintendo' => 'category-02-games',
        'steam' => 'category-02-games',
        'roblox' => 'category-02-games',
        'valorant' => 'category-02-games',
        'spotify' => 'category-03-streaming',
        'netflix' => 'category-03-streaming',
        'google-play' => 'category-01-cards',
        'apple' => 'category-01-cards',
        'wallet' => 'category-05-wallet',
        'mobile' => 'category-04-mobile',
        'social' => 'category-06-social',
    ];

    public static function hero(): string
    {
        return '/img/art/hero-01.webp';
    }

    /**
     * The card render for a product, chosen by its place in the grid.
     *
     * Position, not id: two products whose ids differ by a multiple of the
     * palette length would otherwise land on the same colour and sit next to
     * each other, which is exactly the "same card twice" look we are avoiding.
     */
    public static function cardUrl(int $productId, ?int $position = null): string
    {
        $index = $position === null ? $productId : $position;
        $name = self::CARDS[$index % count(self::CARDS)];

        return '/img/art/'.$name.'-transparent.webp';
    }

    public static function categoryUrl(?string $slug): string
    {
        $tile = self::CATEGORY_TILES[strtolower((string) $slug)] ?? 'category-01-cards';

        return '/img/art/'.$tile.'.webp';
    }

    /** The cutout of a category tile, for places that draw their own surface. */
    public static function categoryCutoutUrl(?string $slug): string
    {
        $tile = self::CATEGORY_TILES[strtolower((string) $slug)] ?? 'category-01-cards';

        return '/img/art/'.$tile.'-transparent.webp';
    }
}
