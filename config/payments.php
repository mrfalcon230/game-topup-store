<?php

use App\Payments\BinancePayGateway;
use App\Payments\BtcPayGateway;
use App\Payments\CoinbaseCommerceGateway;
use App\Payments\FakeGateway;
use App\Payments\FawryGateway;
use App\Payments\KashierGateway;
use App\Payments\NowPaymentsGateway;
use App\Payments\PaymobGateway;
use App\Payments\StripeGateway;
use App\Payments\TapGateway;
use App\Payments\UnverifiedGateway;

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

        'stripe' => [
            'driver' => StripeGateway::class,
            'secret_key' => env('STRIPE_SECRET_KEY'),
            'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        ],

        'nowpayments' => [
            'driver' => NowPaymentsGateway::class,
            'api_key' => env('NOWPAYMENTS_API_KEY'),
            'ipn_secret' => env('NOWPAYMENTS_IPN_SECRET'),
        ],

        'coinbase' => [
            'driver' => CoinbaseCommerceGateway::class,
            'api_key' => env('COINBASE_COMMERCE_API_KEY'),
            'webhook_secret' => env('COINBASE_COMMERCE_WEBHOOK_SECRET'),
        ],

        'btcpay' => [
            'driver' => BtcPayGateway::class,
            'host' => env('BTCPAY_HOST'),
            'store_id' => env('BTCPAY_STORE_ID'),
            'api_key' => env('BTCPAY_API_KEY'),
            'webhook_secret' => env('BTCPAY_WEBHOOK_SECRET'),
        ],

        'binancepay' => [
            'driver' => BinancePayGateway::class,
            'api_key' => env('BINANCEPAY_API_KEY'),
            'api_secret' => env('BINANCEPAY_API_SECRET'),
            'certificate_sn' => env('BINANCEPAY_CERTIFICATE_SN'),
        ],

        // Providers whose API documentation could not be verified at build
        // time. Listed so the inventory is complete and so nobody can switch
        // them on by pasting keys: the driver refuses to run.
        'paygeta' => [
            'driver' => UnverifiedGateway::class, 'key' => 'paygeta', 'label' => 'Paygeta',
            'reason' => 'paygeta.com advertises APIs but publishes no public documentation; merchant onboarding required first.',
        ],
        'geidea' => [
            'driver' => UnverifiedGateway::class, 'key' => 'geidea', 'label' => 'Geidea',
            'reason' => 'Geidea documentation is behind a merchant portal; no public API reference to implement against.',
        ],
        'accept' => [
            'driver' => UnverifiedGateway::class, 'key' => 'accept', 'label' => 'Accept (بنك الإسكندرية)',
            'reason' => 'Accept onboarding is bank-led; the integration guide is issued to the merchant after approval.',
        ],
        'network-international' => [
            'driver' => UnverifiedGateway::class, 'key' => 'network-international', 'label' => 'Network International',
            'reason' => 'Merchant-only documentation; no public API reference.',
        ],
        'paytabs' => [
            'driver' => UnverifiedGateway::class, 'key' => 'paytabs', 'label' => 'PayTabs',
            'reason' => 'PayTabs publishes a merchant-scoped reference; the signature scheme was not verifiable here.',
        ],
        'amazon-payment-services' => [
            'driver' => UnverifiedGateway::class, 'key' => 'amazon-payment-services', 'label' => 'Amazon Payment Services',
            'reason' => 'Requires an Amazon PS merchant account; reference is issued per merchant.',
        ],
        'valu' => [
            'driver' => UnverifiedGateway::class, 'key' => 'valu', 'label' => 'valU / Sympl (BNPL)',
            'reason' => 'BNPL integrations are contract-based; no public self-serve API.',
        ],
        'moyasar' => [
            'driver' => UnverifiedGateway::class, 'key' => 'moyasar', 'label' => 'Moyasar (SA)',
            'reason' => 'Documentation site did not respond at build time; webhook signature scheme unverified.',
        ],
        'hyperpay' => [
            'driver' => UnverifiedGateway::class, 'key' => 'hyperpay', 'label' => 'HyperPay',
            'reason' => 'Merchant-scoped documentation; not verifiable here.',
        ],
        'telr' => [
            'driver' => UnverifiedGateway::class, 'key' => 'telr', 'label' => 'Telr',
            'reason' => 'Merchant-scoped documentation; not verifiable here.',
        ],
        'myfatoorah' => [
            'driver' => UnverifiedGateway::class, 'key' => 'myfatoorah', 'label' => 'MyFatoorah',
            'reason' => 'Merchant-scoped documentation; not verifiable here.',
        ],
        'paypal' => [
            'driver' => UnverifiedGateway::class, 'key' => 'paypal', 'label' => 'PayPal',
            'reason' => 'Receiving payments into an Egyptian account is restricted; webhook verification needs a live app.',
        ],
        'adyen' => [
            'driver' => UnverifiedGateway::class, 'key' => 'adyen', 'label' => 'Adyen',
            'reason' => 'Enterprise onboarding; HMAC scheme is documented but the merchant account is the blocker.',
        ],
        'checkout-com' => [
            'driver' => UnverifiedGateway::class, 'key' => 'checkout-com', 'label' => 'Checkout.com',
            'reason' => 'Merchant-scoped documentation; not verifiable here.',
        ],
        'braintree' => [
            'driver' => UnverifiedGateway::class, 'key' => 'braintree', 'label' => 'Braintree',
            'reason' => 'Not available to Egypt-based merchants; needs a supported entity.',
        ],
        'paddle' => [
            'driver' => UnverifiedGateway::class, 'key' => 'paddle', 'label' => 'Paddle (merchant of record)',
            'reason' => 'Merchant-of-record onboarding is possible for individuals, but the signature scheme was not verified here.',
        ],
        'lemon-squeezy' => [
            'driver' => UnverifiedGateway::class, 'key' => 'lemon-squeezy', 'label' => 'Lemon Squeezy (merchant of record)',
            'reason' => 'Merchant-of-record onboarding is possible for individuals, but the signature scheme was not verified here.',
        ],
        'gumroad' => [
            'driver' => UnverifiedGateway::class, 'key' => 'gumroad', 'label' => 'Gumroad',
            'reason' => 'Digital-goods marketplace rather than a payment API; not suitable for a custom storefront.',
        ],
        'cryptomus' => [
            'driver' => UnverifiedGateway::class, 'key' => 'cryptomus', 'label' => 'Cryptomus',
            'reason' => 'Signature scheme not verified at build time.',
        ],
        'instapay' => [
            'driver' => UnverifiedGateway::class, 'key' => 'instapay', 'label' => 'InstaPay',
            'reason' => 'Not a standalone merchant API: InstaPay is a payment method inside Paymob/Fawry/Kashier/Paygeta flows.',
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
