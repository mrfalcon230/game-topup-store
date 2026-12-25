<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * The store's own artwork.
 *
 * Two sets of files, both rendered for this shop:
 *
 * - `public/img/brands/<platform>.webp` — optional: one picture per brand,
 *   1200x1600, if you have the rights to ship it. The repository ships none,
 *   and the drawn platform mark stands in when the file is absent.
 *   (3:4). Every price of that brand shows the same picture, because the thing
 *   being sold is the brand; the amount is HTML under the title, so a price
 *   change never needs a new image.
 * - `public/img/categories/<slug>.webp` — one square picture per category, for
 *   the "how to shop" tiles.
 *
 * Nothing is drawn at runtime: the old GD card composer wrote a picture per
 * product from logo files that were never in the repository, so a fresh clone
 * served a missing image for every product.
 */
class StoreArt
{
    /**
     * The hero picture. A new render drops in as hero-02.webp (or any higher
     * number) and is picked up with no code change; hero-01 is the fallback.
     */
    public static function hero(): ?string
    {
        // The finished hero lives at /img/hero.webp. A later render can also
        // arrive as /img/art/hero-02.webp and is picked up without a code
        // change; hero-01 is the last fallback.
        if (is_file(public_path('img/hero.webp'))) {
            return '/img/hero.webp';
        }

        for ($n = 9; $n > 1; $n--) {
            $file = sprintf('/img/art/hero-%02d.webp', $n);

            if (is_file(public_path(ltrim($file, '/')))) {
                return $file;
            }
        }

        // Nothing on disk: no path at all. Returning a path to a file the
        // repository does not ship is how a clean checkout gets a 404 on the
        // hero of its own front page.
        return is_file(public_path('img/art/hero-01.webp')) ? '/img/art/hero-01.webp' : null;
    }

    /**
     * The hero picture and the size the file really is, so the <img> reserves
     * the right box whatever ratio the next render arrives in.
     *
     * @return array{url: string, width: int, height: int}
     */
    public static function heroImage(): array
    {
        $url = self::hero();

        if ($url === null) {
            return ['url' => null, 'width' => 0, 'height' => 0];
        }

        $size = @getimagesize(public_path(ltrim($url, '/')));

        return [
            'url' => $url,
            'width' => $size === false ? 1600 : (int) $size[0],
            'height' => $size === false ? 800 : (int) $size[1],
        ];
    }

    /**
     * The brand picture for a product. The catalogue stores the platform, so
     * the card never guesses from an id or a position in the grid.
     */
    /**
     * The brand's own picture, or null when there is none.
     *
     * It used to fall back to the hero render, so a PUBG product showed the
     * hero photo — a green card that reads as Spotify. A product with no
     * brand artwork now gets the drawn platform mark instead of another
     * brand's picture.
     */
    public static function brandUrl(?string $platform): ?string
    {
        $slug = Str::slug((string) $platform);
        $file = '/img/brands/'.$slug.'.webp';

        return is_file(public_path(ltrim($file, '/'))) ? $file : null;
    }

    /**
     * The same picture at the widths a card actually needs.
     *
     * A card is 309px wide on a desk and 231px on a phone, and it was loading
     * the 1200px original: on a slow connection that file is most of the wait
     * before the grid fills in. The smaller files sit next to the original with
     * a -300 / -600 suffix. A picture without them returns null, and the caller
     * keeps the plain src it already had.
     */
    public static function srcset(?string $url): ?string
    {
        if ($url === null || ! str_ends_with($url, '.webp')) {
            return null;
        }

        $base = preg_replace('/\.webp$/', '', $url);
        $sets = [];

        foreach ([300, 600] as $width) {
            $small = $base.'-'.$width.'.webp';

            if (is_file(public_path(ltrim($small, '/')))) {
                $sets[] = $small.' '.$width.'w';
            }
        }

        if ($sets === []) {
            return null;
        }

        $sets[] = $url.' 1200w';

        return implode(', ', $sets);
    }

    /**
     * The square picture for a category tile, by the category's slug.
     */
    public static function categoryUrl(?string $slug): string
    {
        $slug = Str::slug((string) $slug);
        $file = '/img/categories/'.$slug.'.webp';

        return is_file(public_path(ltrim($file, '/'))) ? $file : '/img/categories/01-cards.webp';
    }
}
