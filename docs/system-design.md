# System design

How this service is put together, why, and where it breaks first.

## 1. Shape of the system

```
Browser (Blade + plain JS)          API clients (mobile, partners)
            \                        /
             \                      /
        HTTP  →  Laravel 12 (PHP 8.2+)  →  MySQL/Postgres or SQLite
                    │
                    ├── Services: OrderService, PaymentService, FulfillmentService
                    ├── Queue (database/Redis): FulfillOrder, SendOrderWebhook
                    ├── Scheduler: orders:release-expired, queue:work
                    └── Gateways: Paymob, Fawry, Kashier, ... (PaymentGateway contract)
```

Three entry points share one domain layer: the storefront, the JSON API, and the
admin panel. None of them contains business rules — a controller authorizes,
calls a service and picks a status code. That is what makes the same purchase
behave identically whether it starts in the browser or over the API.

## 2. Layers and why each exists

| Layer | Where | Responsibility |
| --- | --- | --- |
| HTTP | `app/Http/Controllers` | authorize, delegate, choose a status code |
| Validation | `app/Http/Requests` | reject bad input before any domain code runs |
| Domain services | `app/Services` | transactions, invariants, state machines |
| Model | `app/Models` | relations, casts, scopes — no business decisions |
| Serialization | `app/Http/Resources` | one stable JSON shape per entity |
| Async | `app/Jobs` | work that must not block a request |
| Errors | `app/Exceptions` | every domain rule owns its HTTP status and machine code |

## 3. The inventory invariant

The rule that matters: **a code is never sold twice, and a paid order always gets
its codes.**

- Creating an order **reserves** the codes inside the same transaction that
  writes the order (`SELECT ... FOR UPDATE` on available rows, then
  `status = reserved`). Two shoppers racing for the last code cannot both win.
- Cancelling an order (or letting it expire) returns reserved codes to
  `available`.
- Fulfillment converts `reserved → sold`; it never has to go looking for stock
  again, so a paid order cannot be left undelivered because someone else bought
  the last code in between.
- `orders:release-expired` runs every five minutes and cancels unpaid orders
  older than 30 minutes, so a shopper who abandons checkout does not hold stock
  forever.

Measured under concurrency (see `docs/load-testing.md`): 60 simultaneous buyers
against 6 available codes produce exactly 6 accepted orders, 54 refusals with
`insufficient_stock`, zero 5xx, and zero oversell.

## 4. Queues and why fulfillment is not inline

`FulfillOrder` and `SendOrderWebhook` run on the queue with bounded retries and
backoff:

| Job | Tries | Backoff | Why |
| --- | --- | --- | --- |
| `FulfillOrder` | 3 | 10s, 60s, 300s | stock can be topped up minutes later; the buyer is already paid |
| `SendOrderWebhook` | 5 | 5s, 15s, 60s, 180s | the merchant endpoint is outside our control |

The payment webhook must answer the gateway fast: it only settles the payment,
marks the order paid and dispatches `FulfillOrder`. Nothing slow happens inside
that request.

## 5. Idempotency

Three separate mechanisms, each for a different failure:

1. **Client retries** — `POST /orders` requires `Idempotency-Key`. The first
   response is stored and replayed for the same key and body; the same key with
   a different body is a `409`.
2. **Gateway retries** — a payment event id is unique in `payments`, so a
   redelivered webhook is a no-op instead of a second settlement.
3. **Job retries** — `FulfillOrder` checks the order status before acting, so a
   retried job cannot deliver twice.

## 6. Database

- Money is stored as integer minor units; no float arithmetic anywhere.
- `order_items` snapshots `product_name` and `unit_price_minor` so catalog edits
  cannot rewrite history.
- Indexes were added for the queries the app actually runs:
  `products (is_active, platform, price_minor)`,
  `products (is_active, category_id)`,
  `product_codes (product_id, status, id)`,
  `orders (status, created_at)`, `orders (status, paid_at)`.
- N+1 is prevented by `withCount`/`with` on list endpoints, and
  `Model::preventLazyLoading()` is on outside production so a regression fails
  loudly in development instead of quietly costing queries in production.
- Measured query cost: storefront home = **4 queries / 0.7 ms** of database time,
  product page = 4 queries, cart = 0 (it lives in the browser).

### SQLite vs MySQL/Postgres

SQLite serialises writers: under a burst of concurrent checkouts it returns
`database is locked`. Two mitigations are in the code:

- `journal_mode = WAL`, `synchronous = NORMAL`, `busy_timeout = 10s` on the
  SQLite connection, so a second writer waits instead of failing.
- Transaction-level retry with backoff on lock errors, in `OrderService` and in
  the idempotency middleware.

That took a 20-buyer burst from **10 failed requests** to **0**. It is a safety
net, not a scaling strategy: production runs MySQL or Postgres, where the same
code path uses row locks and does not serialise the whole database.

## 7. Caching and rate limiting

- Catalog reads are the hot path; product counts use correlated subqueries that
  are covered by the composite indexes above.
- Config, route and view caches are built in the Docker image (`php artisan
  optimize`), so a request does not re-parse routes or recompile Blade.
- Rate limiting: 60 req/min per token for the API, 5 req/min per IP for login,
  120 req/min per IP for webhooks. Under load the API returns `429` instead of
  falling over — verified in the load test.

## 8. Where it breaks first (capacity model)

Measured on a single-core sandbox with the PHP development server
(`docs/load-testing.md`): throughput flattens at **~15-19 req/s** and latency
grows linearly, while a static file served by the same server shows the same
ceiling. So the first bottleneck is **the PHP process, not the application**:
no opcache in this build, one core, one process pool.

In a real deployment the order of bottlenecks would be:

1. **PHP workers** — raise `pm.max_children` / add pods; each request costs
   ~19 ms of app time, so a modest box serves hundreds of req/s.
2. **Database writes** — checkout writes 3-4 rows in one transaction. This is
   where MySQL/Postgres, connection pooling (ProxySQL/pgbouncer) and shorter
   transactions matter.
3. **Queue workers** — fulfillment is per-order work; scale workers
   horizontally, they are stateless.
4. **SQLite** — not a production database here; it is the local default only.

## 9. Security posture

See the "Security notes" section of the README and `docs/security-review.md` for
the audit and the tests that pin each finding.
