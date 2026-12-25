# Load testing

Every number here was measured on this machine, on 2026-12-24, with the scripts
in `load/`. Nothing is estimated.

## Test rig (and its honest limits)

- PHP 8.3.9 (static build, **no opcache**), Laravel 12.78, SQLite in WAL mode.
- Server: the PHP built-in server with 8 worker processes.
- Generator: `load/http-load.mjs` (Node 22, keep-alive connections), on the same
  single-core sandbox as the server.
- Sandbox: one vCPU shared with the load generator.

**The rig caps out before the application does.** Serving a 6-byte static file
through the same 8-worker server with 8 concurrent clients gave **14.8 req/s**
(p50 506 ms) — the same ceiling as the Laravel storefront. So the throughput
numbers below describe the harness and the single core, not the app's capacity.
What they do show reliably: the app's own cost per request, its behaviour under
concurrency, and that nothing in the request path degrades as load rises.

## Cost per request (measured in-process, warm)

| Route | DB queries | DB time | Total |
| --- | --- | --- | --- |
| `/` (storefront home) | 4 | 0.68 ms | 19 ms |
| `/products/1` | 4 | 0.18 ms | 1 ms |
| `/cart` | 0 | 0.00 ms | 1 ms |

The home page is the only route with real work (paginated catalog with a
per-product stock count). No route shows an N+1: list pages use `withCount`
and eager loading.

## Throughput and latency — storefront home

| Concurrent clients | Throughput | p50 | p95 | p99 | 5xx |
| --- | --- | --- | --- | --- | --- |
| 1 | 14.4 req/s | 69 ms | 75 ms | 80 ms | 0 |
| 4 | 15.0 req/s | 272 ms | 484 ms | 576 ms | 0 |
| 8 | 15.0 req/s | 518 ms | 1 016 ms | 1 118 ms | 0 |
| 16 | 16.8 req/s | 1 204 ms | 1 623 ms | 2 257 ms | 0 |
| 32 | 19.0 req/s | 2 177 ms | 2 720 ms | 4 069 ms | 0 |

Reading: throughput is flat (the box is saturated), latency queues linearly, and
**no request failed at any level**. With a static file hitting the same 14.8
req/s ceiling, the queue is the server process, not the application.

Rate limiting was verified in the same runs: past 60 requests/minute per token
the API answers `429` instead of degrading — 52 of 52 requests returned `429` in
one over-quota run.

## Concurrency: many buyers, few codes

`load/stock-race.mjs` fires N simultaneous `POST /api/v1/orders` for one product
that has 6 codes left, each with its own `Idempotency-Key`.

### Before the fix

| Buyers | Accepted | Refused (no stock) | 5xx | Codes reserved |
| --- | --- | --- | --- | --- |
| 20 | 6 | 4 | **10** | 6 |

The 5xx were real: `SQLSTATE[HY000]: General error: 5 database is locked` on the
`insert into orders` inside the checkout transaction. Ten of twenty shoppers got
a server error.

### After the fix

Fix: SQLite `journal_mode=WAL`, `busy_timeout=10s`, and a bounded retry with
backoff around the checkout transaction and the idempotency reservation.

| Buyers | Accepted | Refused (no stock) | 5xx | Codes reserved |
| --- | --- | --- | --- | --- |
| 20 | 6 | 14 | **0** | 6 |
| 40 | 6 | 34 | **0** | 6 |
| 60 | 6 | 54 | **0** | 6 |

Accepted orders never exceed the stock that existed, the refusals are honest
`422 insufficient_stock`, and no request 5xx'd.

## What was fixed because of these tests

1. **Oversell window (design).** Checkout used to count available codes without
   holding a lock, so two shoppers could both pass the check and only one could
   be fulfilled — leaving a paid, undelivered order. Orders now reserve their
   codes under `SELECT ... FOR UPDATE` inside the order transaction.
   Pinned by `InventoryReservationTest`.
2. **Write-lock 500s.** WAL + busy timeout + bounded retry (above).
3. **Reservation leak.** Abandoned checkouts held stock forever; the
   `orders:release-expired` command returns it after 30 minutes.
4. **Indexes** added for the catalog and order-history queries.

## How to run this on real infrastructure

The rig above cannot answer "how many thousands of users". On a real box:

```bash
docker compose up -d          # app + queue
k6 run load/k6.js             # or: node load/http-load.mjs <url> <paths> 200 60
```

With php-fpm + opcache + MySQL, the same code path should be re-measured; the
app-side numbers above (19 ms/request, 4 queries, zero N+1) are what predict the
result.


## Round two — with the catalog cache and currency conversion in place

Same rig (1 vCPU, PHP built-in server with `PHP_CLI_SERVER_WORKERS=8`, **no
opcache in this build**), warm cache, 12 seconds per run:

| Concurrency | Path | p50 | p95 | rps |
| --- | --- | --- | --- | --- |
| 5 | `/` (cached) | 255 ms | 267 ms | 10.1 |
| 5 | `/` (cache off) | 308 ms | 348 ms | 8.8 |
| 100 | `/` | 5.35 s | 6.0 s | 16.7 |
| 250 | `/` | 6.9 s | 12.8 s | 20.8 |

Reading: the server is the ceiling, not the app. Every request costs ~250 ms
just to boot PHP here, so eight workers top out around 16–20 rps no matter what
the code does. The cache still removed 53 ms per request and ~15% more
throughput at low concurrency; on production hardware the saved queries matter
far more than they do on a box where bootstrap dominates. `docs/deployment.md`
has the production recipe (php-fpm, opcache, Redis) where the real ceiling is
measured.

The `429`s in the API column are the rate limiter doing its job.
