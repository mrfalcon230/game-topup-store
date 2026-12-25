# Payment gateways

`config/payments.php` registers 30 gateways. Six have real drivers with the
signature scheme each provider documents; the rest are inventoried in
`docs/payment-gateways.md` with the reason they are not wired.

| Gateway | Region | Signature | Setup |
| --- | --- | --- | --- |
| Paymob | Egypt | HMAC-SHA512 | `docs/gateways/paymob.md` |
| Kashier | Egypt / Gulf | hash | `docs/gateways/kashier.md` |
| Stripe | global | `Stripe-Signature` | `docs/gateways/stripe.md` |
| NOWPayments | crypto | IPN HMAC-SHA512 | `docs/gateways/nowpayments.md` |
| Coinbase Commerce | crypto | HMAC-SHA256 | `docs/gateways/coinbase.md` |
| BTCPay Server | crypto, self-hosted | `BTCPay-Sig` | `docs/gateways/btcpay.md` |
| fakegateway | demo only | HMAC-SHA256 | none |

## How the shop picks one

`PAYMENT_PROVIDER` names the default. Keys can also be entered in
`/admin/payments`, where they are encrypted with `APP_KEY`, masked in the UI, and
gated behind a connection test — a gateway whose test has not passed is not
offered at checkout.

## Adding one

1. Implement `App\Payments\PaymentGateway`: `createCheckout`, `parseWebhook`,
   `refund`, `testConnection`, `isConfigured`.
2. Verify the webhook signature with `hash_equals` over the **raw body**, never
   over a re-encoded array.
3. Compare the amount in the webhook with the order total and refuse a mismatch.
4. Refuse to report `isConfigured()` on a placeholder key.
5. Add a file here: what it needs, where the key goes, how to test it.

## The demo gateway

`fakegateway` signs webhooks with an HMAC so the real checkout and webhook paths
run in the demo. It refuses to be configured in production, and it never uses a
secret published in this repository: when it sees one, it mints a per-install key
and keeps it in `storage/app/fakegateway.secret`.
