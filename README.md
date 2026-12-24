# Topup — a digital goods store, ready to sell

<p align="center"><img src="docs/brand/logo.svg" width="96" alt="Topup Store logo"></p>

**بالعربي:** متجر شحن رقمي كامل — كتالوج وسلة ودفع ببوابات مصرية وخليجية، تسليم أكواد أوتوماتيك، لوحة تحكم، وواجهة API للموزّعين — بواجهة عربية من اليمين للشمال.

**Writing:** [mrfalcon230.github.io](https://mrfalcon230.github.io) — notes from building this store: the bugs that showed up in production, the numbers measured, and the decisions I took back.

A complete storefront for selling game top-ups, gift cards and digital codes:
catalog, cart, checkout, payment gateways, automatic code delivery, an admin
panel, and a JSON API for anything else you want to build on top.

Built with Laravel 12, PHP 8.2+ (tested on 8.3), Blade + Tailwind + plain
JavaScript, and PHPUnit. No Alpine: the cart and checkout are hand-written JS,
so the Content-Security-Policy needs no `'unsafe-eval'`. Ships in demo mode so
you can run it in two minutes, then switch on a real payment gateway when you
are ready.

![tests](https://img.shields.io/badge/tests-393%20methods-brightgreen)

---

## Screenshots

Real pages from the demo build (`php artisan migrate --seed`), Arabic interface,
right to left:

| Storefront | Product grid |
| --- | --- |
| ![Storefront home](docs/screenshots/storefront-home.png) | ![Product grid](docs/screenshots/storefront-grid.png) |

| Cart | Admin dashboard |
| --- | --- |
| ![Cart](docs/screenshots/cart.png) | ![Admin dashboard](docs/screenshots/admin-dashboard.png) |

## What you get

**Storefront**
- Product grid with search, platform filters and categories
- Product page with stock and delivery expectations
- Cart (plain JS + `localStorage`) — shoppers can browse before signing in
- Checkout with the payment methods you enable
- Order tracking with a status timeline and the delivered codes
- Customer account with order history
- Nine currencies (EGP, SAR, AED, USD, KWD, QAR, OMR, BHD, JOD) with a switcher,
  stored exchange rates and the right number of decimals per currency
- Sign in with Google, Facebook or Apple — each one appears only after the
  store owner's keys pass a connection test
- RTL Arabic interface, self-hosted Arabic font, responsive layout

**Admin panel**
- Dashboard: today's orders and revenue, orders awaiting delivery, low stock
- Products: create, edit, activate/deactivate
- Code inventory: bulk add, CSV import/export
- Orders: filter, inspect, confirm an offline payment, see delivered codes
- Users and roles
- Store settings (name, support email, low-stock threshold)
- Payment gateways: enter keys, test the connection, see which are live
- Currencies: rates, which currencies shoppers may pick, the base currency
- Social sign-in: client keys per provider with a real connection test

**Partner API**
- API keys with scopes and a per-key rate limit
- Catalog, stock and prices in every enabled currency, already converted
- A delta feed (`/catalog/changes`) and signed webhooks for syncing
- Orders paid from the account balance, atomically, with idempotent retries
- Self-service key management: create, rotate, revoke, see last use and IP
- Reference at `/api/docs` (served locally, works offline) and `docs/api-reseller.md`
- Supplier feeds pulled in through database mappings: preview before saving,
  markup, missing-item handling, and hand-edited prices are never overwritten

**API**
- Token auth (register, login, refresh, logout)
- Catalog, orders, checkout, webhooks
- API Resources, Form Requests, proper status codes
- `Idempotency-Key` on order creation
- Rate limiting per token and per IP

**Under the hood**
- Money as integer minor units — no float arithmetic
- Stock reserved at checkout, released on cancel or after 30 minutes
- Queued fulfillment and outbound webhooks with retry and backoff
- Signed payment webhooks, idempotent settlement
- Cached catalog pages, retired automatically when the catalog changes
- Exchange rates refreshed on a schedule; checkout reads only the stored rate
- 264 tests / 918 assertions, Pint-clean, GitHub Actions, Docker

## Requirements

| Component | Version |
| --- | --- |
| PHP | 8.2+ with `pdo`, `mbstring`, `openssl`, `sqlite3` or `pdo_mysql` |
| Composer | 2.x |
| Node | 20+ (only to build CSS/JS) |
| Database | SQLite (default), MySQL 8, or PostgreSQL |

## Install

```bash
composer install
npm install && npm run build

cp .env.example .env
php artisan key:generate

touch database/database.sqlite
php artisan migrate --seed

php artisan serve          # http://localhost:8000
php artisan queue:work     # second terminal: delivers codes
```

Seeded logins: `admin@topup.test` and `customer@topup.test`, both `password`.

> **Before any public deployment, change these.** The seed exists so the demo runs out of the box;
> a live store must not keep a known admin password. Set a strong one and drop the demo accounts.

**Docker:**

```bash
docker compose up --build  # app on :8000 plus a queue worker
```

## Demo mode

Out of the box `PAYMENT_PROVIDER=fakegateway`: checkout completes, the order is
marked paid and the codes are delivered, without any merchant account. That is
how a buyer can try the store before signing up anywhere.

## Payments

30 gateways are registered, 6 have real drivers with verified signature schemes:

| Gateway | Region | Status |
| --- | --- | --- |
| Paymob | Egypt | implemented — HMAC-SHA512 webhook |
| Kashier | Egypt/Gulf | implemented — hash checked against their published vector |
| Stripe | global (supported countries) | implemented — `Stripe-Signature` with tolerance |
| NOWPayments | crypto | implemented — IPN HMAC-SHA512 |
| Coinbase Commerce | crypto | implemented — webhook HMAC-SHA256 |
| BTCPay Server | crypto, self-hosted | implemented — `BTCPay-Sig` |
| Binance Pay | crypto | implemented — HMAC-SHA512 over timestamp/nonce/body |
| Tap, Fawry | Gulf / Egypt | skeleton — refuses to run until its signature is confirmed |
| 20 more | — | inventoried with the reason they are not wired |

`docs/payment-gateways.md` answers the two questions that decide what you can
actually use: **what each provider requires legally**, and **whether it opens
for an Egyptian individual without a commercial registry**. Short version: card
acquiring in Egypt needs the registry; crypto rails (NOWPayments, BTCPay) and
merchant-of-record platforms (Paddle, Lemon Squeezy) are the routes open to an
individual.

Keys can be entered from the admin panel (encrypted with `APP_KEY`, masked in
the UI, gated behind a connection test) or through `.env`.
Step-by-step for each gateway: `docs/install-payments.md`.

## Configuration

| Variable | Purpose |
| --- | --- |
| `PAYMENT_PROVIDER` | Gateway used by the storefront (`fakegateway` = demo) |
| `FAKEGATEWAY_WEBHOOK_SECRET` | Signing secret for the demo gateway |
| `PAYMOB_*`, `KASHIER_*`, `STRIPE_*`, `NOWPAYMENTS_*`, `COINBASE_*`, `BTCPAY_*`, `BINANCEPAY_*` | Gateway credentials |
| `ORDER_WEBHOOK_URL` / `ORDER_WEBHOOK_SECRET` | Where fulfilled orders are reported back to |
| `DB_*` | Database connection |

Every key in `.env.example` has a comment saying where to find it.

## Tests

```bash
php artisan test      # 393 test methods
./vendor/bin/pint --test
```

Covers: auth, catalog permissions, pricing and stock rules, idempotency replays,
webhook signatures for six gateways, fulfillment, inventory reservation under
concurrency, rate limiting, the storefront, the admin panel, the payment settings
flow, and a security suite (SQL injection, XSS, CSRF, IDOR, mass assignment,
credential and code leakage, upload limits).

## Documentation

- `docs/system-design.md` — layers, queues, indexes, caching, capacity model
- `docs/load-testing.md` — measured RPS/latency and the concurrency tests
- `docs/security-review.md` — the audit, what was fixed, what is still open
- `docs/payment-gateways.md` — the full gateway inventory and legal requirements
- `docs/install-payments.md` — per-gateway setup

## License

Commercial license. You may deploy this store for one business; you may not
resell or redistribute the source. (MIT for the demo data and docs.)
