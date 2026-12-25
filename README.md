# game-topup-store — self-hosted game top-up store for Laravel

An **open source**, **self-hosted game top-up store** built with **Laravel 12**: sell **PUBG UC**, **Free Fire** diamonds and other game top-ups, gift cards and digital codes. Runs with `docker compose up` — no accounts, no API keys, no paid services.

The storefront ships in **twenty-two languages — Arabic (RTL) and English (LTR) among them** — with a language switch in the header, and every product is either a **top-up** (delivered to a player ID) or a **code** (a gift card). Order status follows fulfilment, not payment: **paid → processing → fulfilled** for manual top-ups, and the admin records who shipped it and when.

<p align="center"><img src="docs/brand/logo.svg" width="96" alt="Topup Store logo"></p>

**Version 1.0.0** — see [`CHANGELOG.md`](CHANGELOG.md).

**Writing:** [mrfalcon230.github.io](https://mrfalcon230.github.io) — notes from building this store: the bugs that showed up in production, the numbers measured, and the decisions I took back.

A complete storefront for selling game top-ups, gift cards and digital codes:
catalog, cart, checkout, payment gateways, automatic code delivery, an admin
panel, and a JSON API for anything else you want to build on top.

Built with Laravel 12, PHP 8.2+ (tested on 8.3), Blade + Tailwind + plain
JavaScript. No Alpine: the cart and checkout are hand-written JS,
so the Content-Security-Policy needs no `'unsafe-eval'`. Ships in demo mode so
you can run it in two minutes, then switch on a real payment gateway when you
are ready.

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
- Pint-clean, Docker

## Requirements

| Component | Version |
| --- | --- |
| PHP | 8.2+ with `pdo`, `pdo_mysql`, `mbstring`, `openssl` |
| Composer | 2.x |
| Node | 20+ (only to build CSS/JS) |
| Database | **MySQL 8+** (default). SQLite works for a quick look with no server; it has one writer, so it is not the production choice |

**Migrations verified on MySQL 8 (MariaDB 10.11) — fresh install in 8 seconds.**
All 51 migrations ran from empty: 262 products, 2,096 codes, 4 orders, 2 users.

## Install

### The one command

```bash
git clone https://github.com/mrfalcon230/game-topup-store.git
cd game-topup-store
cp .env.example .env
docker compose up
```

Open <http://localhost:8000>. That is the whole setup: no API key, no account,
no external service. MySQL, the app, a queue worker and the scheduler start
together; the first boot runs the migrations and seeds the catalogue. The app
container waits for MySQL's health check before it starts, and only the app runs
migrations — three containers racing `migrate` on a first boot is how a
migrations table gets corrupted.

Everything runs on `mock`/`manual` drivers out of the box:

| Concern | Default | What it does |
| --- | --- | --- |
| Payments | `fakegateway` | checkout completes, order marked paid, codes delivered |
| Player-ID check | `PLAYER_VERIFY_DRIVER=manual` | the ID is stored and flagged for a human to check before the top-up |
| Mail | `log` | messages land in `storage/logs/laravel.log` |
| Storage | `local` | files stay on disk |
| Queue / cache / sessions | `database` | no Redis needed |

The `APP_KEY` in `docker-compose.yml` is a published demo value so sessions
survive a restart. Replace it before you take real money.

### Without Docker

```bash
composer install
npm install && npm run build
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
php artisan queue:work   # second terminal: delivers codes
```

MySQL 8+ is the default connection. SQLite works for a quick look but has one
writer: two shoppers checking out at the same moment queue behind each other.

Seeded logins (development only):

- **Admin** — the address in `ADMIN_EMAIL`, with the password from `ADMIN_PASSWORD`.
  With no `ADMIN_PASSWORD` set, the seeder prints a random one once and refuses
  to run at all in production.
- **Demo customer** — `customer@example.com` / `topup-demo-2026`. Created only
  outside production.

The demo payment gateway (`fakegateway`) is a **development** gateway: it signs
webhooks with `FAKEGATEWAY_WEBHOOK_SECRET`, which ships as a development value.
In production it is refused — the app will not boot with
`PAYMENT_PROVIDER=fakegateway`, and a real gateway must be configured before the
store can take money.

### On a real server

A browser installer handles the parts that need a database and a writable
`.env`: requirements, connection test, `APP_KEY`, migrations and catalogue, the
admin account, store settings. Seven steps, then it locks itself and `/install`
answers 404 for good.

```bash
sudo bash install.sh --domain shop.example.com --email me@example.com
```

The script installs nginx, MySQL and PHP, writes the vhost and the first `.env`,
and gets the certificate. `docs/DEPLOY-VPS.md` covers the same steps by hand;
`docs/DEPLOY-SHARED.md` is the cPanel route for hosts without SSH, where the
installer is the only way in. `docs/INSTALL-VERIFICATION.md` lists what was
actually run against a clean copy and what was not.

> **`ADMIN_PASSWORD` is required for a production seed.** With `APP_ENV=production`
> and no `ADMIN_PASSWORD`, `php artisan migrate --seed` stops instead of creating
> an admin with a known password. That is deliberate, and it is the first thing
> a fresh deploy trips over: set `ADMIN_EMAIL` and `ADMIN_PASSWORD` before the
> first migrate.

> **Before any public deployment, change these.** The seed exists so the demo runs out of the box;
> a live store must not keep a known admin password. Set a strong one and drop the demo accounts.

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

## Languages

Twenty-two locale folders under `lang/`: `ar`, `de`, `en`, `es`, `fa`, `fr`, `hi`,
`id`, `it`, `ja`, `ko`, `ms`, `nl`, `pl`, `pt_BR`, `ru`, `th`, `tr`, `uk`, `ur`,
`vi`, `zh_CN`. Arabic and English are the two the shop was written in; the rest
are translations of the same keys.

The visitor picks a language in the header, and the choice is stored on the
account and in the session. `scripts/i18n-parity.php` compares every locale
against `en` and lists the missing or extra keys, and `scripts/scan-hardcoded-ar.php`
fails when a Blade file holds a literal instead of a key.

Adding a language: copy `lang/en`, translate the values, add the locale to
`config/locales.php`. No Blade file changes.

## Configuration

| Variable | Purpose |
| --- | --- |
| `PAYMENT_PROVIDER` | Gateway used by the storefront (`fakegateway` = demo) |
| `FAKEGATEWAY_WEBHOOK_SECRET` | Signing secret for the demo gateway |
| `PAYMOB_*`, `KASHIER_*`, `STRIPE_*`, `NOWPAYMENTS_*`, `COINBASE_*`, `BTCPAY_*`, `BINANCEPAY_*` | Gateway credentials |
| `ORDER_WEBHOOK_URL` / `ORDER_WEBHOOK_SECRET` | Where fulfilled orders are reported back to |
| `DB_*` | Database connection |

Every key in `.env.example` has a comment saying where to find it.

## What this build is for

**The current design is for trying out and developing the shop.** For production:
MySQL, Redis, queue workers and a CDN — the measurements, the numbers behind
them and the order to do it in are in `docs/SCALING.md`.

Measured, both databases:

- **MySQL 8 (MariaDB 10.11), one box:** 100 simultaneous buyers on one product →
  **100 of 100 orders, zero failures, zero deadlocks**, p95 **30.6 s**. 50 buyers
  on one product → 50/50 with 38 lock waits averaging 60 ms; 50 buyers on 50
  products → 50/50 with 6 waits averaging 41 ms. **On MySQL no order is lost —
  the shop gets slow, it does not fall over.** The hot-row contention is real
  (6.3× fewer waits with 50 products) but throughput does not move, because the
  ceiling on this box is PHP, not the database.
- **SQLite:** 20 simultaneous buyers → 4 of 20 orders returned 500 with
  `database is locked`, ≈1.9 orders/sec.
- **The first thing to break is speed, not correctness:** 150 concurrent
  browsers → zero failures, p95 36.6 s, with one core, four PHP workers and no
  OPcache.

Every number here is a **floor, not a ceiling**: no OPcache in this build and one
vCPU. The full table, the method and the order to fix things in is
`docs/SCALING.md`.

## Password reset

`/forgot-password` sends a one-hour, single-use link; `/reset-password/{token}`
sets the new password. The request form answers the same sentence whether or not
the address has an account, and a completed reset deletes the user's other
sessions and rotates the remember token — a password change is what someone does
when they think a stranger has their login. With `MAIL_MAILER=log` the mail lands
in `storage/logs/laravel.log`, so the flow is testable with no mail account.

## Project structure

```
app/
  Addons/              addon loader, manifest, hooks
  Http/Controllers/    Web (storefront), Admin, Api/V1, Install
  Installer/           the browser installer: requirements, database, environment
  Models/  Services/   orders, payments, fulfillment, currency, wallet, reviews
  Support/             helpers: money, player ID, store art, locales, audit
config/                app, themes, locales, addons, payment gateways
database/              migrations and seeders (demo catalogue: 262 products)
docker/                nginx config, PHP ini, entrypoint
docs/                  deployment, security, design, gateways, providers
lang/                  twenty-two locales
packages/player-verify standalone player-ID verification package
public/                built assets, brand artwork and thumbnails
resources/
  css/  js/            Tailwind input, hand-written cart and checkout
  views/               Blade: storefront, admin, install, errors
routes/                web, api, install
scripts/               backup, restore drill, secret scan, header and port checks
storage/               logs, cache, uploaded files
```

## Documentation

- `docs/SCALING.md` — load test, the orders/sec equation, users → architecture → cost
- `docs/system-design.md` — layers, queues, indexes, caching, capacity model
- `docs/load-testing.md` — measured RPS/latency and the concurrency tests
- `docs/SECURITY.md` — the blue-team audit, what was fixed, what is still open
- `docs/payment-gateways.md` — the full gateway inventory and legal requirements
- `docs/install-payments.md` — per-gateway setup
- `docs/DEPLOY-VPS.md` — a VPS from an empty server to HTTPS
- `docs/DEPLOY-SHARED.md` — cPanel, no SSH
- `docs/INSTALL-VERIFICATION.md` — what the installer was tested against

## Contributing

Bugs, translation fixes and new gateway drivers are all welcome. Read
[`CONTRIBUTING.md`](CONTRIBUTING.md) first: it says how to run the shop locally,
what a pull request should contain, and the house style for comments and commit
messages. Everyone taking part is expected to follow
[`CODE_OF_CONDUCT.md`](CODE_OF_CONDUCT.md).

Security problems do not go in a public issue; [`SECURITY.md`](SECURITY.md) has
the address and what to include.

## License

MIT — see [`LICENSE`](LICENSE). Use it, change it, sell what you build with it.
The demo catalogue, brand artwork and documentation ship under the same terms.
