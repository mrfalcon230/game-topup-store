<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Drivers, in order
    |--------------------------------------------------------------------------
    |
    | The first provider that returns a real nickname wins. Comma separated.
    | Available: shop2game, codashop, midasbuy, evogamestore, gameidchecker
    |
    */
    'driver' => env('PLAYER_VERIFY_DRIVER', 'manual'),

    // Generic key/url used by any keyed provider that has no own value set.
    'key' => env('PLAYER_VERIFY_KEY', ''),
    'url' => env('PLAYER_VERIFY_URL', ''),

    'timeout' => (int) env('PLAYER_VERIFY_TIMEOUT', 6),
    'cache_ttl' => (int) env('PLAYER_VERIFY_CACHE_TTL', 600),
    'negative_ttl' => (int) env('PLAYER_VERIFY_NEGATIVE_TTL', 300),
    'cache_prefix' => env('PLAYER_VERIFY_CACHE_PREFIX', 'player_verify'),

    'shop2game' => [
        // Cookie + client id captured from a browser ON THIS SERVER's IP.
        // Both are optional: without them a cold server call is usually challenged.
        'cookie' => env('PLAYER_VERIFY_SHOP2GAME_COOKIE', ''),
        'client_id' => env('PLAYER_VERIFY_SHOP2GAME_CLIENTID', ''),
        'app_id' => (int) env('PLAYER_VERIFY_SHOP2GAME_APPID', 100067),
    ],

    'codashop' => [
        // One entry per storefront. Free Fire price points move; read them from
        // the product page JSON (pricePoints[].id / .price) when a call stops working.
        'storefronts' => [
            [
                'locale' => 'id-id',
                'page' => 'https://www.codashop.com/id-id/free-fire',
                'shop_lang' => 'id_ID',
                'vpp_id' => '270288',
                'price' => '200000.0000',
                'voucher' => 'FREEFIRE',
            ],
            [
                'locale' => 'en-my',
                'page' => 'https://www.codashop.com/en-my/free-fire',
                'shop_lang' => 'en_MY',
                'vpp_id' => '3',
                'price' => '1.43',
                'voucher' => 'FREEFIRE',
            ],
        ],
    ],

    'midasbuy' => [
        'key' => env('PLAYER_VERIFY_MIDASBUY_KEY', ''),
        'iv' => env('PLAYER_VERIFY_MIDASBUY_IV', ''),
        'ctoken' => env('PLAYER_VERIFY_MIDASBUY_CTOKEN', ''),
        'ctoken_ver' => env('PLAYER_VERIFY_MIDASBUY_CTOKEN_VER', '1.0.1'),
        'app_id' => env('PLAYER_VERIFY_MIDASBUY_APPID', '1450015065'),
        'zone_id' => env('PLAYER_VERIFY_MIDASBUY_ZONEID', '1'),
    ],

    'evogamestore' => [
        'key' => env('PLAYER_VERIFY_EVOGAMESTORE_KEY', ''),
        'url' => env('PLAYER_VERIFY_EVOGAMESTORE_URL', 'https://gamecheck.evogamestore.com'),
    ],

    'gameidchecker' => [
        'key' => env('PLAYER_VERIFY_GAMEIDCHECKER_KEY', ''),
        'url' => env('PLAYER_VERIFY_GAMEIDCHECKER_URL', 'https://gameidchecker.com'),
        // Set when you go through the RapidAPI gateway instead of the direct key.
        'rapidapi_host' => env('PLAYER_VERIFY_GAMEIDCHECKER_RAPIDAPI_HOST', ''),
    ],

];
