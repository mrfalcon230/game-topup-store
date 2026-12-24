<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Payment providers
    |--------------------------------------------------------------------------
    |
    | Each provider signs its webhook with an HMAC of the raw request body.
    | The secret is per provider so a leaked key can be rotated one at a time.
    |
    */

    'default' => env('PAYMENT_PROVIDER', 'fakegateway'),

    'providers' => [
        'fakegateway' => [
            'secret' => env('FAKEGATEWAY_WEBHOOK_SECRET'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Outbound webhook
    |--------------------------------------------------------------------------
    |
    | Where the API reports fulfilled orders back to the merchant. Signed with
    | the same HMAC scheme used on inbound webhooks.
    |
    */

    'outbound_webhook' => [
        'url' => env('ORDER_WEBHOOK_URL'),
        'secret' => env('ORDER_WEBHOOK_SECRET'),
    ],

];
