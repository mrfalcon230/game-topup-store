# Changelog

All notable changes to this project are recorded here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses
[semantic versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.0] - 2026-12-25

First release: a storefront, an admin panel and a partner API for selling game
top-ups, gift cards and digital codes.

### Storefront

- Product grid with search, platform filters and category shelves
- Product page with stock, delivery expectations, reviews and a sticky buy bar on phones
- Cart in plain JavaScript over `localStorage`, so a visitor can browse before signing in
- Checkout with a mandatory checkout key, so a double submit cannot place two orders
- Order tracking with a status timeline and the delivered codes
- Customer account with order history
- Nine currencies with a switcher, stored exchange rates and the right decimals per currency
- Twenty-two interface locales, Arabic right to left and English left to right among them
- Brand artwork at two thumbnail sizes, with a text fallback when an image is missing
- Four store themes, chosen in the admin panel, with a live preview

### Admin panel

- Dashboard: today's orders and revenue, orders awaiting delivery, low stock
- Products, code inventory with bulk add and CSV import/export, orders, users and roles
- Payment gateways: enter keys, test the connection, see which ones are live
- Currencies, social sign-in providers, notification settings, store settings
- Addon system with an example addon
- Audit log for password, role, order, product and coupon changes, with alerts

### Installer and deployment

- Browser installer: requirements, database connection test, `APP_KEY`, migrations,
  catalogue, admin account, store settings, then it locks itself
- `install.sh` for a fresh Ubuntu or Debian VPS: nginx, MySQL, PHP, TLS, cron, queue worker
- Guides for a VPS and for cPanel shared hosting
- `scripts/backup.sh` and `scripts/restore-drill.sh`

### Security

- Signed payment webhooks, idempotent settlement, per-key API isolation
- Rate limits per visitor and per API key, security headers on every response
- Secret scanner and a pre-commit hook
- The app refuses to boot in production with the demo payment gateway, the published
  demo `APP_KEY`, or an empty `TRUSTED_PROXIES`

### Payments

- Paymob, Kashier, Stripe, PayPal-style redirects, Binance Pay, Coinbase Commerce,
  NOWPayments, BTCPay Server, plus a local demo gateway
- Skeleton drivers for Fawry, Tap, Moyasar, HyperPay, Telr, MyFatoorah, PayTabs,
  Geidea, Accept, Network International, Adyen, Checkout.com and Braintree

### Known limits

- The Docker Compose demo has not been run on a machine with Docker available; the
  container port mapping and the entrypoint were checked with the scripts in `scripts/`
- MySQL is the tested database; SQLite works for a quick look but has a single writer
- Automatic player-ID verification depends on providers that answer from a real browser;
  the default driver is `manual`
