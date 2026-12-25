# btcpay

**Region:** crypto, self-hosted

BTCPay-Sig header, HMAC-SHA256 over the raw body. Needs the store URL and the store token. Nothing leaves your server.

## Setup

1. Get the credentials above.
2. Put them in `/admin/payments` (encrypted with `APP_KEY`) or in `.env`.
3. Press **Test connection**. A gateway whose test has not passed is not offered at checkout.
4. Pay for one cheap order yourself before you announce the shop.

## Webhook

Point the provider at `/api/v1/webhooks/payments/btcpay`. The signature is checked against the raw body, and the amount is checked against the order total; a mismatch is refused and logged.
