# Payment gateways

One contract (`App\Payments\PaymentGateway`), one driver per provider, and a
manager that only offers gateways whose credentials exist. The checkout never
talks to a provider directly; every incoming webhook is verified by that
provider's own driver before `PaymentService::settle()` sees it.

30 gateways are registered in `config/payments.php`. Six have real drivers;
the rest are `UnverifiedGateway` placeholders that **refuse to run** and carry
the reason in their config entry.

## The two questions that decide what is usable today

Column A: what the provider requires legally.
Column B: can an Egyptian individual **without a commercial registry** open it?

Legend: yes / no / conditional or unverified · `doc` = taken from the
provider's public documentation at build time · `unverified` = not confirmed.

### Egypt

| Gateway | Driver | A — legal requirements | B — opens without a commercial registry? |
| --- | --- | --- | --- |
| Paymob | **implemented** `doc` | Commercial registry, tax card, owner national ID, bank account, KYC | conditional some wallet-only products onboard individuals; card acceptance needs the registry `unverified` |
| Fawry | skeleton (inert) | Signed merchant agreement, commercial registry, tax card, bank account | no |
| Kashier | **implemented** `doc` | Commercial registry, tax card, bank account, KYC | conditional `unverified` |
| Paygeta | not implemented | Merchant account + KYC | conditional `unverified` — no public API docs at all |
| Geidea | not implemented | Commercial registry, bank account | no |
| Accept (Bank of Alexandria) | not implemented | Bank merchant account, registry, tax card | no |
| Network International | not implemented | Enterprise merchant account | no |
| PayTabs Egypt | not implemented | Registry, bank account, KYC | no |
| Amazon Payment Services | not implemented | Registry, bank account, Amazon approval | no |
| valU / Sympl (BNPL) | not implemented | Contract-based BNPL agreement | no |
| InstaPay | not implemented | Not a merchant API — a rail used *inside* Paymob/Fawry/Kashier/Paygeta | — |

### Gulf

| Gateway | Driver | A — legal requirements | B — opens for an Egyptian individual? |
| --- | --- | --- | --- |
| Tap | skeleton (inert) | Gulf entity (CR), bank account, KYC | no needs a Gulf company |
| Moyasar | not implemented | Saudi CR | no |
| HyperPay | not implemented | Gulf CR | no |
| Telr | not implemented | UAE CR | no |
| MyFatoorah | not implemented | Kuwaiti CR | no |
| PayTabs (Gulf) | not implemented | Gulf CR | no |

### Global

| Gateway | Driver | A — legal requirements | B — opens for an Egyptian individual? |
| --- | --- | --- | --- |
| Stripe | **implemented** `doc` | A business in a Stripe-supported country | no Egypt is not supported; yes via a UAE entity |
| PayPal | not implemented | PayPal business account | no receiving into an Egyptian account is restricted |
| Adyen | not implemented | Enterprise contract | no |
| Checkout.com | not implemented | Enterprise contract | no Egypt not covered |
| Braintree | not implemented | Supported-country entity | no |
| Paddle (merchant of record) | not implemented | Individual sellers accepted, tax details required | conditional **yes for individuals** — Paddle is the merchant of record; payouts need a bank/Payoneer `unverified` |
| Lemon Squeezy (merchant of record) | not implemented | Individual sellers accepted | conditional **yes for individuals** `unverified` |
| Gumroad | not implemented | Individual sellers | conditional yes, but it is a marketplace, not a payment API for a custom storefront |

### Crypto

| Gateway | Driver | A — legal requirements | B — opens for an Egyptian individual? |
| --- | --- | --- | --- |
| Binance Pay | **implemented** `doc` | Binance account + KYC | conditional **yes in many jurisdictions**, subject to Binance's country rules `unverified` |
| Coinbase Commerce | **implemented** `doc` | Coinbase account | conditional **yes** for individuals `unverified` |
| NOWPayments | **implemented** `doc` | Email + payout wallet, non-custodial | yes **yes** — no KYC for merchants, by design |
| BTCPay Server | **implemented** `doc` | Self-hosted server + wallet | yes **yes** — no third party, no KYC |
| Cryptomus | not implemented | Account + KYC | conditional `unverified` |

**The short answer for right now:** with no commercial registry, the realistic
routes are the crypto rails (NOWPayments and BTCPay need no KYC at all) and the
merchant-of-record platforms (Paddle, Lemon Squeezy), which sell on your behalf
and pay you out. Card acquiring in Egypt requires the registry.

## What each driver actually verifies

| Driver | Checkout | Webhook verification | Tested |
| --- | --- | --- | --- |
| `fakegateway` | local redirect | HMAC-SHA256 over the raw body (`X-Signature`) | yes |
| `paymob` | auth token → order → payment key → iframe | HMAC-SHA512 over Paymob's documented key order | yes unit test builds the expected string independently |
| `kashier` | hosted page with an order hash | HMAC-SHA256 over sorted `signatureKeys`, `x-kashier-signature` | yes matches Kashier's published test vector `606a8a…4bec` |
| `stripe` | Checkout Session | `Stripe-Signature: t=…,v1=…`, HMAC-SHA256 of `{t}.{body}`, 5-minute tolerance | yes including stale-timestamp rejection |
| `nowpayments` | invoice | HMAC-SHA512 over the payload with sorted keys, `x-nowpayments-sig` | yes |
| `coinbase` | charge | HMAC-SHA256 of the raw body, `X-CC-Webhook-Signature` | yes |
| `btcpay` | invoice | `BTCPay-Sig: sha256=…` over the raw body | yes |
| `binancepay` | order | HMAC-SHA512 of `timestamp\nnonce\nbody\n` | yes |
| `tap`, `fawry` | — | **refuse to run** until their signature scheme is confirmed | — |

None of the real drivers has been run against a provider sandbox: that needs
merchant credentials. The signature maths is verified; the integration is not.

## Settlement rules (identical for every gateway)

1. Checkout creates the order and **reserves its codes**.
2. The webhook is the only thing that marks an order paid.
3. `PaymentService::settle()` is idempotent on the gateway's event id, settles
   the existing payment row (never a second one), marks the order paid and
   queues `FulfillOrder`.
4. A duplicate webhook is a no-op; a failed payment leaves the order pending;
   an abandoned checkout is cancelled by `orders:release-expired` after 30
   minutes and its codes go back to stock.

## Adding a gateway

1. Implement `PaymentGateway` (five methods).
2. Register it in `config/payments.php` with its credentials from `.env`.
3. Point the provider's webhook at `/api/v1/webhooks/payments/{key}`.
4. Write a test that signs a payload with the provider's documented scheme and
   asserts both the accepted and the rejected case.
5. Run one sandbox transaction end to end and confirm the payment row, the order
   status and the delivered codes.
