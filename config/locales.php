<?php

/*
|--------------------------------------------------------------------------
| Where a visitor comes from, and what that means for language and money
|--------------------------------------------------------------------------
|
| One row per country: the language to open the shop in, and the currency to
| show prices in. Nothing here calls a geolocation service — the country comes
| from a header the proxy already sets, or from the browser's own language.
|
| A language only counts if lang/<code> exists, and a currency only counts if
| the shop has a rate for it. Anything else falls back to the settings, never
| to a hard-coded English.
|
*/

return [

    // Read in this order; the first one that names a country wins.
    'country_headers' => [
        'CF-IPCountry',        // Cloudflare
        'X-Vercel-IP-Country', // Vercel
        'X-Geo-Country',       // nginx with the geo module
        'X-Country-Code',
    ],

    // Named by the map, not yet chargeable: the seeder for these comes next.
    'pending_currencies' => [
        'LBP', 'IQD', 'SYP', 'YER', 'SDG', 'LYD', 'TND', 'DZD', 'MAD',
        'GBP', 'CAD', 'AUD', 'NZD', 'ZAR', 'NGN', 'KES', 'GHS', 'SGD', 'MYR', 'PHP',
        'INR', 'PKR', 'BDT', 'HKD', 'CHF', 'MXN', 'ARS', 'CLP', 'COP', 'PEN',
        'BRL', 'TRY', 'RUB', 'UAH', 'PLN', 'SEK', 'NOK', 'DKK', 'CZK', 'HUF',
        'RON', 'IDR', 'THB', 'VND', 'JPY', 'KRW', 'CNY', 'TWD', 'ILS', 'IRR',
    ],

    'countries' => [
        'EG' => ['ar', 'EGP'],
        'SA' => ['ar', 'SAR'],
        'AE' => ['ar', 'AED'],
        'KW' => ['ar', 'KWD'],
        'QA' => ['ar', 'QAR'],
        'BH' => ['ar', 'BHD'],
        'OM' => ['ar', 'OMR'],
        'JO' => ['ar', 'JOD'],
        'LB' => ['ar', 'LBP'],
        'IQ' => ['ar', 'IQD'],
        'SY' => ['ar', 'SYP'],
        'YE' => ['ar', 'YER'],
        'PS' => ['ar', 'ILS'],
        'SD' => ['ar', 'SDG'],
        'LY' => ['ar', 'LYD'],
        'TN' => ['ar', 'TND'],
        'DZ' => ['ar', 'DZD'],
        'MA' => ['ar', 'MAD'],
        'MR' => ['ar', 'USD'],
        'SO' => ['ar', 'USD'],
        'DJ' => ['ar', 'USD'],
        'KM' => ['ar', 'USD'],
        'US' => ['en', 'USD'],
        'GB' => ['en', 'GBP'],
        'IE' => ['en', 'EUR'],
        'CA' => ['en', 'CAD'],
        'AU' => ['en', 'AUD'],
        'NZ' => ['en', 'NZD'],
        'ZA' => ['en', 'ZAR'],
        'NG' => ['en', 'NGN'],
        'KE' => ['en', 'KES'],
        'GH' => ['en', 'GHS'],
        'SG' => ['en', 'SGD'],
        'MY' => ['en', 'MYR'],
        'PH' => ['en', 'PHP'],
        'IN' => ['en', 'INR'],
        'PK' => ['en', 'PKR'],
        'BD' => ['en', 'BDT'],
        'HK' => ['en', 'HKD'],
        'FR' => ['fr', 'EUR'],
        'BE' => ['fr', 'EUR'],
        'LU' => ['fr', 'EUR'],
        'MC' => ['fr', 'EUR'],
        'SN' => ['fr', 'EUR'],
        'CI' => ['fr', 'EUR'],
        'CM' => ['fr', 'EUR'],
        'DE' => ['de', 'EUR'],
        'AT' => ['de', 'EUR'],
        'CH' => ['de', 'CHF'],
        'ES' => ['es', 'EUR'],
        'MX' => ['es', 'MXN'],
        'AR' => ['es', 'ARS'],
        'CL' => ['es', 'CLP'],
        'CO' => ['es', 'COP'],
        'PE' => ['es', 'PEN'],
        'IT' => ['it', 'EUR'],
        'PT' => ['pt', 'EUR'],
        'BR' => ['pt', 'BRL'],
        'TR' => ['tr', 'TRY'],
        'RU' => ['ru', 'RUB'],
        'UA' => ['uk', 'UAH'],
        'PL' => ['pl', 'PLN'],
        'NL' => ['nl', 'EUR'],
        'SE' => ['sv', 'SEK'],
        'NO' => ['no', 'NOK'],
        'DK' => ['da', 'DKK'],
        'CZ' => ['cs', 'CZK'],
        'HU' => ['hu', 'HUF'],
        'RO' => ['ro', 'RON'],
        'ID' => ['id', 'IDR'],
        'TH' => ['th', 'THB'],
        'VN' => ['vi', 'VND'],
        'JP' => ['ja', 'JPY'],
        'KR' => ['ko', 'KRW'],
        'CN' => ['zh_CN', 'CNY'],
        'TW' => ['zh_CN', 'TWD'],
        'IL' => ['he', 'ILS'],
        'IR' => ['fa', 'IRR'],
    ],

    // The browser's own preference, when no country header arrives: the first
    // two letters of Accept-Language, mapped to a code we actually ship.
    'language_aliases' => [
        'ar' => 'ar',
        'en' => 'en',
        'es' => 'es',
        'fr' => 'fr',
        'de' => 'de',
        'pt' => 'pt',
        'it' => 'it',
        'ru' => 'ru',
        'tr' => 'tr',
        'hi' => 'hi',
        'ur' => 'ur',
        'id' => 'id',
        'ms' => 'ms',
        'zh' => 'zh_CN',
        'ja' => 'ja',
        'ko' => 'ko',
        'vi' => 'vi',
        'th' => 'th',
        'nl' => 'nl',
        'pl' => 'pl',
        'uk' => 'uk',
        'fa' => 'fa',
        'he' => 'he',
        'sv' => 'sv',
        'no' => 'no',
        'da' => 'da',
        'cs' => 'cs',
        'hu' => 'hu',
        'ro' => 'ro',
    ],
];
