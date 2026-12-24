# Turning on a payment gateway

The store ships in **demo mode**: `PAYMENT_PROVIDER=fakegateway` takes orders and
marks them paid without money moving, so a buyer can try the whole flow in two
minutes. To take real money, configure a gateway — from the admin panel or from
`.env`, whichever the hosting allows.

## Option A — from the admin panel (no server access needed)

1. Log in as an admin → **بوابات الدفع** (Payment gateways).
2. Paste the keys for your provider → **حفظ المفاتيح**.
3. Press **اختبار الاتصال**. The gateway stays invisible at checkout until this
   passes.
4. Point the provider's webhook at
   `https://your-domain/api/v1/webhooks/payments/{gateway}`.

Keys are encrypted with `APP_KEY` before they are stored, and the panel never
renders a stored key back — blank fields keep the old value.

## Option B — from `.env`

Same keys, set as environment variables (see `.env.example`), then
`php artisan config:cache`. A gateway configured this way is live as soon as its
keys are valid.

---

## Paymob (Egypt — cards, wallets, InstaPay)

1. Create a merchant account at <https://paymob.com> (commercial registry + tax
   card + national ID + bank account).
2. In the dashboard: **Developers → API keys** → copy the **API key**.
3. **Developers → Payment integrations** → create an integration (card, wallet,
   or both) → copy the **integration ID**.
4. **Developers → iFrames** → copy the **iframe ID**.
5. **Developers → HMAC** → copy the **HMAC secret**.
6. Fill in `PAYMOB_API_KEY`, `PAYMOB_INTEGRATION_ID`, `PAYMOB_IFRAME_ID`,
   `PAYMOB_HMAC_SECRET`, then test the connection.
7. Webhook URL: `/api/v1/webhooks/payments/paymob` (Paymob calls it with the
   `hmac` query parameter; the driver recomputes HMAC-SHA512 over Paymob's
   documented field order).

## Kashier (Egypt/Gulf — cards, wallets)

1. Create a merchant account at <https://kashier.io>.
2. Dashboard → **Integrations** → copy the **Merchant ID (MID)** and the
   **Payment API key**.
3. Fill in `KASHIER_MID`, `KASHIER_API_KEY`, `KASHIER_MODE=test` first.
4. Webhook URL: `/api/v1/webhooks/payments/kashier` — the driver verifies
   `x-kashier-signature` over the sorted `signatureKeys`.
5. Move `KASHIER_MODE` to `live` after one successful test payment.

## Stripe (needs a supported-country business — not Egypt)

1. Create the account in a supported country (UAE works for a Gulf entity).
2. **Developers → API keys** → copy the **secret key** (`sk_...`).
3. **Developers → Webhooks → Add endpoint** → URL
   `https://your-domain/api/v1/webhooks/payments/stripe`, subscribe to
   `checkout.session.completed` → copy the **signing secret** (`whsec_...`).
4. Fill in `STRIPE_SECRET_KEY`, `STRIPE_WEBHOOK_SECRET`, test the connection.
5. Use test keys first; Stripe's test cards work end to end.

## NOWPayments (crypto, no KYC for merchants)

1. Sign up at <https://nowpayments.io>, set the payout wallet.
2. **Store settings → Payments → API keys** → create an API key.
3. **Store settings → Payments → IPN** → set the callback URL
   `https://your-domain/api/v1/webhooks/payments/nowpayments` and copy the
   **IPN secret**.
4. Fill in `NOWPAYMENTS_API_KEY`, `NOWPAYMENTS_IPN_SECRET`, test the connection.
5. Their sandbox works with a sandbox API key — run one test invoice.

## Coinbase Commerce (crypto)

1. Create a Commerce account, connect a wallet.
2. **Settings → Security → API keys** → create a key.
3. **Settings → Webhooks** → add `https://your-domain/api/v1/webhooks/payments/coinbase`
   → copy the **shared secret**.
4. Fill in `COINBASE_COMMERCE_API_KEY`, `COINBASE_COMMERCE_WEBHOOK_SECRET`.

## BTCPay Server (self-hosted crypto, no KYC)

1. Deploy a BTCPay Server (their Docker guide), create a store and a wallet.
2. **Store → Access tokens** → create a token with invoice permissions.
3. **Store → Webhooks** → add `https://your-domain/api/v1/webhooks/payments/btcpay`
   → set a secret.
4. Fill in `BTCPAY_HOST`, `BTCPAY_STORE_ID`, `BTCPAY_API_KEY`,
   `BTCPAY_WEBHOOK_SECRET`.

## Binance Pay (crypto)

1. Create a Binance merchant account, complete KYC.
2. **Merchant Admin → Developers** → create API keys, download the certificate,
   note the **certificate serial number**.
3. Fill in `BINANCEPAY_API_KEY`, `BINANCEPAY_API_SECRET`,
   `BINANCEPAY_CERTIFICATE_SN`.
4. Set the callback URL to `/api/v1/webhooks/payments/binancepay`.

---

## Verifying any gateway

```bash
# 1. the gateway appears at checkout
php artisan tinker --execute="print_r(app(App\Payments\PaymentGatewayManager::class)->available());"

# 2. a signed test webhook settles the order
php artisan test --filter=PaymentWebhookTest

# 3. the provider's sandbox: one real test payment, then check
php artisan tinker --execute="echo App\Models\Payment::latest()->first()->toJson();"
```

The payment row, the order status (`paid` → `fulfilled`) and the delivered codes
are the proof. A driver existing is not proof.

## Gateways that are not wired

`docs/payment-gateways.md` lists every gateway in the inventory, what it needs
legally, whether it opens for an Egyptian individual without a commercial
registry, and which drivers refuse to run until their signature scheme is
confirmed.
