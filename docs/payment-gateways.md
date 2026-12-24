# Payment gateways

One contract, one driver per provider. The checkout never talks to a provider
directly: it asks `PaymentGatewayManager` which gateways are configured, opens a
`CheckoutSession`, and every incoming webhook is verified by that gateway's own
driver before `PaymentService::settle()` sees it.

```
app/Payments/
  PaymentGateway.php          the contract: key, label, isConfigured, createCheckout, parseWebhook, refund
  PaymentGatewayManager.php   resolves a key to a driver, lists only configured gateways
  FakeGateway.php             local/test gateway with the same HMAC rule
  PaymobGateway.php           implemented from Paymob's published docs
  KashierGateway.php          implemented from Kashier's published docs
  TapGateway.php              skeleton, refuses to run until its webhook signature is confirmed
  FawryGateway.php            skeleton, refuses to run until its signature composition is confirmed
```

A gateway is only offered at checkout when its credentials exist, so a fresh
clone runs on `fakegateway` and nothing pretends to be live.

## Status, honestly

| Gateway | Methods | Driver status | What was actually verified |
| --- | --- | --- | --- |
| **Paymob** | cards, wallets, InstaPay (through Accept) | **Implemented** | Flow (auth token, order, payment key, iframe) and the **HMAC-SHA512 webhook** over Paymob's documented key order. Unit-tested against a hand-built expected string. **Not executed against the sandbox: no credentials.** |
| **Kashier** | cards, wallets | **Implemented** | Order hash matches Kashier's **published test vector** (`606a8a...4bec`) and webhook verification over sorted `signatureKeys` is tested both ways. **No sandbox run: no credentials.** |
| **Fawry** | reference number, wallets, cards | **Skeleton, inert** | Fawry's developer portal did not respond at build time, and its charge signature is composed from merchant-specific fields. The driver refuses to run until the composition is confirmed against the merchant's own Fawry document. |
| **Tap** | cards, Apple Pay, mada (Gulf) | **Skeleton, inert** | Charge endpoint (`POST /v2/charges`) is documented and noted; the webhook `hashstring` field order is not verified, so webhook parsing is deliberately not implemented. |
| **Paygeta** | Vodafone Cash, InstaPay, Orange Cash, cards | **Not implemented** | paygeta.com advertises APIs but publishes no public documentation. Needs merchant onboarding first. |
| **InstaPay / Vodafone Cash** | wallets | Reachable **through** Paymob/Fawry/Kashier/Paygeta | Neither is a standalone merchant API; they are payment methods inside an acquirer's flow. |
| **Stripe** | cards | Not implemented | Stripe does not onboard Egypt-based businesses; it fits a Gulf entity (UAE). Confirm current availability before integrating. |
| **PayPal** | wallet | Not implemented | Not a fit for an Egyptian merchant account receiving payments; confirm before relying on it. |

## What each provider asks of the merchant

These are onboarding requirements, not code requirements. They are the reason a
"working gateway" is a business step, not a coding step.

| Provider | Typical requirements to accept real money |
| --- | --- |
| Paymob | Egyptian commercial registry + tax card, national ID of the owner, a bank account in the business name, KYC review |
| Kashier | Commercial registry + tax card, bank account, KYC review |
| Fawry | Signed merchant agreement, commercial registry, tax card, bank account |
| Tap | Gulf entity (CR), bank account, KYC; different onboarding per country |
| Paygeta | Merchant account + KYC; API credentials issued after onboarding |

Fees are contractual and per merchant; none of the providers publish a rate that
could be verified here, so this document does not quote percentages.

## Configuration

```dotenv
PAYMENT_PROVIDER=fakegateway      # what the storefront uses

PAYMOB_API_KEY=
PAYMOB_INTEGRATION_ID=
PAYMOB_IFRAME_ID=
PAYMOB_HMAC_SECRET=

KASHIER_MID=
KASHIER_API_KEY=
KASHIER_MODE=test

TAP_SECRET_KEY=
TAP_WEBHOOK_VERIFIED=false

FAWRY_MERCHANT_CODE=
FAWRY_SECURITY_KEY=
FAWRY_SIGNATURE_VERIFIED=false
```

## How a payment settles

1. Checkout creates the order (codes reserved) and `PaymentService::startCheckout`
   opens a payment row for the configured gateway.
2. The gateway redirects the shopper back; the **webhook** is the only thing that
   marks an order paid.
3. `POST /api/v1/webhooks/payments/{provider}` resolves the driver, which
   verifies the signature and returns a normalised `PaymentEvent`.
4. `PaymentService::settle()` is idempotent on the gateway's event id, settles
   the existing payment row (never a second one), marks the order paid and
   dispatches `FulfillOrder`.
5. Duplicate webhooks are no-ops; a failed payment leaves the order pending; an
   abandoned checkout is cancelled by `orders:release-expired` after 30 minutes.

## Turning a gateway on

1. Get merchant credentials from the provider.
2. Put them in `.env` (never in the repository).
3. Point the provider's webhook URL at `/api/v1/webhooks/payments/{provider}`.
4. Run one sandbox transaction and confirm the payment row, the order status and
   the delivered codes — that is the test that proves the integration, not the
   driver existing.
