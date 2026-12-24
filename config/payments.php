<?php

use App\Payments\FakeGateway;
use App\Payments\FawryGateway;
use App\Payments\KashierGateway;
use App\Payments\PaymobGateway;
use App\Payments\TapGateway;

return [

    /*
    |--------------------------------------------------------------------------
    | Default gateway
    |--------------------------------------------------------------------------
    |
    | Used by the storefront checkout. Each gateway is only offered when its
    | credentials are present, so a fresh clone runs on the fake gateway.
    |
    */

    'default' => env('PAYMENT_PROVIDER', 'fakegateway'),

    'gateways' => [

        'fakegateway' => [
            'driver' => FakeGateway::class,
            'secret' => env('FAKEGATEWAY_WEBHOOK_SECRET'),
        ],

        'paymob' => [
            'driver' => PaymobGateway::class,
            'base_url' => env('PAYMOB_BASE_URL', 'https://accept.paymob.com'),
            'api_key' => env('PAYMOB_API_KEY'),
            'integration_id' => env('PAYMOB_INTEGRATION_ID'),
            'iframe_id' => env('PAYMOB_IFRAME_ID'),
            'hmac_secret' => env('PAYMOB_HMAC_SECRET'),
        ],

        'kashier' => [
            'driver' => KashierGateway::class,
            'mid' => env('KASHIER_MID'),
            'api_key' => env('KASHIER_API_KEY'),
            'mode' => env('KASHIER_MODE', 'test'),
        ],

        'tap' => [
            'driver' => TapGateway::class,
            'secret_key' => env('TAP_SECRET_KEY'),
            'webhook_verified' => env('TAP_WEBHOOK_VERIFIED', false),
        ],

        'fawry' => [
            'driver' => FawryGateway::class,
            'merchant_code' => env('FAWRY_MERCHANT_CODE'),
            'security_key' => env('FAWRY_SECURITY_KEY'),
            'signature_verified' => env('FAWRY_SIGNATURE_VERIFIED', false),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Outbound webhook
    |--------------------------------------------------------------------------
    */

    'outbound_webhook' => [
        'url' => env('ORDER_WEBHOOK_URL'),
        'secret' => env('ORDER_WEBHOOK_SECRET'),
    ],

];
