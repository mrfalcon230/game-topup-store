# Topup API

A REST API for a digital top-up and gift-card store: a product catalog with
code inventory, orders, payment webhooks and queued fulfillment.

It is a small service on purpose. Every part of it is something a real store
needs on its first day: customers authenticate, browse the catalog, place an
order, pay through a gateway, and receive a redeemable code without a human
touching anything.

It also ships a storefront and an admin panel, because a payments API nobody can
use is half a product: customers browse, add to a cart, check out and follow
their order until the codes arrive; staff manage the catalog, the code
inventory, the orders, the users and the store settings.

**Stack:** PHP 8.3, Laravel 12, Laravel Sanctum, Blade + Tailwind + Alpine (Vite),
SQLite (any Laravel-supported database works), PHPUnit 11, Laravel Pint, Docker.

## What it does

- **Token auth** with Sanctum: register, login, refresh (token rotation) and logout.
- **Catalog** of digital products with per-product code inventory and admin-only writes.
- **Orders** priced entirely server-side, with stock checks and a guarded status machine.
- **Payments** settled by a signed gateway webhook, safe against gateway retries.
- **Fulfillment** as a queued job that claims codes from inventory and marks the order delivered.
- **Outbound webhook** telling the merchant an order was fulfilled, signed with the same HMAC scheme.
- **Idempotent order creation** through an `Idempotency-Key` header, so a client retry never charges twice.
- **Rate limiting** per token for the API, per IP for login and webhooks.

## The storefront and the admin panel

- **Store** — product grid with search and platform filters, product page, cart
  (Alpine + `localStorage`, so a visitor can shop before signing in), checkout,
  and an order tracking page that shows the delivered codes.
- **Account** — the customer's profile and their order history.
- **Admin** — dashboard (today's orders and revenue, orders awaiting delivery,
  low stock), products, code inventory with CSV import/export, orders with a
  manual "confirm payment" action, users and roles, and store settings.
- **RTL Arabic** throughout, with a self-hosted Noto Kufi Arabic font.

The web UI talks to the same services as the API (`OrderService`,
`PaymentService`, `FulfillmentService`), so a purchase made in the storefront and
a purchase made through the API take exactly the same path.

## Quick start

```bash
composer install
npm install && npm run build
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan serve
```

The seeder creates two users (`admin@topup.test` and `customer@topup.test`, both
with the password `password`), six products, code inventory, and a few orders in
different states so the admin panel has something to show.

### With Docker

```bash
docker compose up --build
```

The app runs on <http://localhost:8000> and a second container runs the queue
worker. SQLite and storage live in named volumes, so the data survives a
restart.

Run the queue worker in a second terminal so paid orders get delivered:

```bash
php artisan queue:work
```

## Running the tests

```bash
php artisan test
```

76 tests, 306 assertions, running against in-memory SQLite. The suite covers the
auth flow, catalog permissions, order pricing and stock rules, idempotency
replays, webhook signatures, fulfillment, the outbound webhook, the rate
limiters, the money value object, and the storefront and admin screens
(including that a customer cannot reach the panel or another customer's order).

Code style is enforced with Pint:

```bash
./vendor/bin/pint --test
```

## Endpoints

| Method | Path | Auth | Notes |
| --- | --- | --- | --- |
| POST | `/api/v1/auth/register` | – | Returns a token |
| POST | `/api/v1/auth/login` | – | 5 requests/minute per IP |
| GET | `/api/v1/auth/me` | token | Current user |
| POST | `/api/v1/auth/refresh` | token | Revokes the calling token, returns a new one |
| POST | `/api/v1/auth/logout` | token | Revokes the calling token |
| GET | `/api/v1/products` | – | Active products, `?q=` and `?platform=` filters |
| GET | `/api/v1/products/{id}` | – | Includes available stock |
| POST | `/api/v1/products` | admin | Create |
| PATCH | `/api/v1/products/{id}` | admin | Update |
| DELETE | `/api/v1/products/{id}` | admin | Soft delete |
| GET | `/api/v1/orders` | token | The caller's orders |
| POST | `/api/v1/orders` | token | Requires `Idempotency-Key` |
| GET | `/api/v1/orders/{id}` | owner/admin | |
| POST | `/api/v1/orders/{id}/cancel` | owner/admin | Pending orders only |
| POST | `/api/v1/orders/{id}/checkout` | owner/admin | Opens a pending payment |
| POST | `/api/v1/webhooks/payments/{provider}` | signature | Called by the gateway |

### A full purchase, end to end

```bash
# 1. Log in
TOKEN=$(curl -s -X POST http://localhost:8000/api/v1/auth/login \
  -H 'Content-Type: application/json' \
  -d '{"email":"customer@topup.test","password":"password"}' | jq -r .token)

# 2. Place an order (idempotent)
curl -s -X POST http://localhost:8000/api/v1/orders \
  -H "Authorization: Bearer $TOKEN" \
  -H 'Content-Type: application/json' \
  -H 'Idempotency-Key: 5f2c1a9e-0d6b-4c47-9a1e-7f0f5b2c1a9e' \
  -d '{"items":[{"product_id":1,"quantity":1}]}'

# 3. Open the payment
curl -s -X POST http://localhost:8000/api/v1/orders/1/checkout \
  -H "Authorization: Bearer $TOKEN"

# 4. The gateway calls us back (signature over the exact request body)
BODY='{"event_id":"evt_1","order_reference":"ORD-XXXXXXXXXX","status":"succeeded"}'
SIG=$(printf '%s' "$BODY" | openssl dgst -sha256 -hmac "$FAKEGATEWAY_WEBHOOK_SECRET" -r | cut -d' ' -f1)
curl -s -X POST http://localhost:8000/api/v1/webhooks/payments/fakegateway \
  -H 'Content-Type: application/json' -H "X-Signature: $SIG" -d "$BODY"
```

The webhook marks the order paid and queues `FulfillOrder`, which assigns codes
from inventory and dispatches the merchant webhook.

## Architecture decisions

**Money is an integer, never a float.** Every amount is stored in the currency's
minor unit (`price_minor`, `total_minor`) and arithmetic goes through the
`App\Support\Money` value object. Floats are the classic way to lose a piastre
per order and only notice at reconciliation.

**Prices are snapshotted onto the order line.** `order_items` keeps
`product_name` and `unit_price_minor` at the moment of purchase. Editing the
catalog later must not rewrite the history of an order someone already paid for.

**Controllers are thin.** Request validation lives in Form Requests, business
rules in `App\Services` (`OrderService`, `PaymentService`,
`FulfillmentService`), and serialization in API Resources. A controller's job is
to authorize, delegate and pick a status code.

**Business rule violations are exceptions with their own HTTP status.** Each
`DomainException` subclass carries a status code and a stable machine-readable
code (`insufficient_stock`, `invalid_order_transition`, `idempotency_conflict`).
They are rendered once in `bootstrap/app.php`, so no controller needs a
try/catch and every error looks the same.

**The order status machine is explicit.** `App\Enums\OrderStatus` owns the
allowed transitions, so "can this order be cancelled?" is one call rather than
scattered `if` checks. Illegal transitions are rejected with 409.

**Order creation is idempotent.** `POST /orders` requires an `Idempotency-Key`.
The middleware stores the first response and replays it for the same key and
body; the same key with a different body is a 409. Without this, a client that
retries after a timeout creates a second order.

**Payment state changes only through the signed webhook.** The API never marks
an order paid on its own word. The webhook signature is verified with
`hash_hmac` over the raw request body and compared with `hash_equals`; the
gateway's event id is unique in the database, so a redelivered event is a no-op.

**Fulfillment is queued and locks inventory.** `FulfillOrder` runs on the queue
with backoff, so a slow supplier cannot hold the gateway's request open, and
codes are claimed inside a transaction with `lockForUpdate` so two workers can
never hand the same code to two customers. If stock is missing, the order stays
`paid` and the job retries rather than silently delivering a partial order.

**Lazy loading is blocked outside production.** `Model::preventLazyLoading()` is
on in the local environment, so an N+1 query fails loudly during development
instead of quietly costing money in production.

## Security notes

- Every admin route sits behind the `auth` **and** `admin` middleware; every
  order page is authorized through `OrderPolicy`, so a customer can only open
  their own orders.
- All state-changing forms carry a CSRF token; the session is regenerated on
  login and invalidated on logout.
- Prices are read from the database, never from the request body, and the cart
  is priced again on the server at checkout.
- Payment state only changes from a signed webhook (HMAC-SHA256 over the raw
  body, compared with `hash_equals`) or an explicit admin action.
- Redeemable codes are hidden from the API and from the inventory listing; only
  the buyer sees their own codes, on their own order page.
- Rate limiting is per token for the API and per IP for login and webhooks.
- Secrets live in the environment; nothing sensitive is committed and `.env` is
  ignored.

## Layout

```
app/
  Enums/            Currency, OrderStatus, PaymentStatus, ProductCodeStatus, UserRole
  Events/           OrderPaid, OrderFulfilled
  Exceptions/       DomainException and its specific subclasses
  Http/
    Controllers/Api/V1/
    Middleware/     EnsureIdempotencyKey, ForceJsonResponse
    Requests/       Form Request validation
    Resources/      API Resources
  Jobs/             FulfillOrder, SendOrderWebhook
  Models/           User, Product, ProductCode, Order, OrderItem, Payment, IdempotencyKey
  Policies/         OrderPolicy, ProductPolicy
  Services/         OrderService, PaymentService, FulfillmentService
  Http/Controllers/Web/   storefront, cart, checkout, account
  Http/Controllers/Admin/ dashboard, products, codes, orders, users, settings
  Support/          Money
resources/views/    Blade templates (store, auth, admin)
```

## Configuration

| Variable | Purpose |
| --- | --- |
| `FAKEGATEWAY_WEBHOOK_SECRET` | HMAC secret the gateway signs its webhook with |
| `ORDER_WEBHOOK_URL` | Where fulfilled orders are reported back to |
| `ORDER_WEBHOOK_SECRET` | Secret used to sign that outbound webhook |

## License

MIT.
