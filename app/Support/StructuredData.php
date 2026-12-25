<?php

namespace App\Support;

use App\Models\Product;

/**
 * The JSON-LD blocks a search engine reads.
 *
 * They are built here, in PHP, and not written into a Blade template. Blade
 * reads `@context` in a template as one of its own directives, so the literal
 * key was compiled into PHP source and that source went out inside the JSON to
 * every visitor: the structured data was invalid and the page leaked code.
 */
class StructuredData
{
    private const FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP;

    /**
     * The schema.org keys that start with an @, kept here as constants.
     *
     * Written out in a Blade template, `@context`, `@type` and `@id` are read as
     * Blade directives and compiled into PHP source that then ships inside the
     * JSON. A template that needs them uses these names instead.
     */
    public const CONTEXT = '@context';

    public const TYPE = '@type';

    public const ID = '@id';

    /**
     * Who the shop is and how to search it, the same on every page.
     */
    public static function site(): string
    {
        $home = url('/');

        return self::encode([
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'Organization',
                    '@id' => $home.'#organization',
                    'name' => __('shop.brand'),
                    'url' => $home,
                    // The store's own mark, not a brand we resell. Search
                    // engines read this as the shop's identity.
                    'logo' => asset('img/topup/mark-96.svg'),
                ],
                [
                    '@type' => 'WebSite',
                    '@id' => $home.'#website',
                    'url' => $home,
                    'name' => __('shop.brand'),
                    'inLanguage' => str_replace('_', '-', app()->getLocale() === 'ar' ? 'ar-EG' : 'en-US'),
                    'publisher' => ['@id' => $home.'#organization'],
                    'potentialAction' => [
                        '@type' => 'SearchAction',
                        'target' => $home.'?q={search_term_string}',
                        'query-input' => 'required name=search_term_string',
                    ],
                ],
            ],
        ]);
    }

    /**
     * Where this product sits: the shop, its platform, the product itself.
     */
    public static function breadcrumbs(Product $product): string
    {
        return self::encode([
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'الرئيسية', 'item' => route('store.index')],
                ['@type' => 'ListItem', 'position' => 2, 'name' => $product->platform, 'item' => route('store.index', ['platform' => $product->platform])],
                ['@type' => 'ListItem', 'position' => 3, 'name' => $product->name],
            ],
        ]);
    }

    private static function encode(array $data): string
    {
        return (string) json_encode($data, self::FLAGS);
    }
}
