# Scaling: where this store breaks, measured

**This build is for the experiment, not for production.** For production: MySQL 8+
(or Postgres), Redis for sessions/cache/queue, queue workers, and more than one app
box. The numbers below say why, and at what point.


> **Note on the test suite (repo16):** the runs below were taken before the suite
> was executed against MySQL. It has since been: **517 tests / 3,037 assertions
> green on MySQL 8.4.5** (`php artisan test` with `DB_CONNECTION=mysql`, from the
> extracted release archive), and `migrate --seed` on a fresh `topup` database
> takes 4.8 s. The load numbers below are unchanged by that.

**One-line answer:** order throughput tops out at **≈1.8 orders/sec** on the box I
measured on. On **SQLite that ceiling shows up as lost orders** (4 of 20 buyers got
a 500 with `database is locked`). On **MySQL the same load loses nothing** — buyers
wait, the longest ~59 ms per row lock, and every order lands. Reads never error
after the rate-limit fix; at 150 concurrent browsers p95 grows to 36 s.

Everything here is measured on one machine, with the caveats in the next section.
Where a number is an extrapolation, it says so.

## Test environment (read before quoting any number)

| Item | Value |
| --- | --- |
| CPU / RAM | **1 vCPU / 2 GB** — the load generator shares that single core with the app |
| PHP | 8.3.32 static (static-php-cli), **no OPcache in this build** |
| Web server | PHP built-in server, `PHP_CLI_SERVER_WORKERS=4` (not nginx + php-fpm) |
| Load tool | k6 v2.4.0 |
| SQLite runs | build `repo12d`, database file on tmpfs (`/dev/shm`) |
| MySQL runs | build `repo13`, **MariaDB 10.11.20**, datadir on tmpfs, `innodb_buffer_pool_size=256M` |
| Data | 262 products · 20 000 codes on product 1 · 18–500 codes on products 2–51 · 202 users |
| Buyers | each virtual buyer is a **separate account** and a **separate `X-Forwarded-For`**, so no two share a rate-limit bucket |

Three things push these numbers **down** against a real deployment, and one pushes
them **up**:

1. **No OPcache.** Every request recompiles the framework. On this box one Laravel
   API request costs 0.3–1.7 s of CPU, most of it compilation. A normal
   nginx+fpm box with OPcache is several times faster per worker. **I could not
   measure that factor** — the available PHP build has no OPcache.
2. **One core shared with k6.** Past ~8 VUs, the load generator competes with PHP.
3. **4 workers.** A real box runs 8–16 per vCPU.
4. (upward) **tmpfs for both databases.** Real disk is slower, especially for SQLite.

## Table 1 — SQLite (build `repo12d`)

| Scenario | Concurrency | Throughput | p95 | Outcome |
| --- | --- | --- | --- | --- |
| Browse (list + show) | 1 | 2.34 req/s | 557 ms | 0 failures |
| Browse | 8 | 2.27 req/s | 6.15 s | 20% 429 † |
| Browse ramp 10→150 | 150 | 5.0 req/s | 27.0 s | 77.5% 429 † |
| Single buyer, serial | 1 | 3.37 req/s | 434 ms | 3/3 created |
| **20 buyers, one product** | 20 | **1.88 orders/s** | 6.8 s | **16/20 created · 4 × 500** · 8 `database is locked` |
| **50 buyers, one product** | 50 | **1.76 orders/s** | 16.2 s | 45/50 created · 10 `database is locked` |
| **50 buyers, 50 different products** | 50 | **1.87 orders/s** | 13.9 s | 44/50 created · 12 `database is locked` |

† The 429s are the old rate limiter (60/min per IP), not the database. See the
rate-limit section; it was fixed in `repo12e`.

**Why 50 products performed the same as one product on SQLite:** SQLite has a
single writer for the whole database. `lockForUpdate()` in
`StockClaimer::candidates()` cannot lock a row — it waits for the database write
lock. On SQLite **every row is the hot row**, and spreading buyers across
products changes nothing.

`OrderService::create()` retries 6 times with 100 ms × attempt backoff, but only
for the SQLite message `database is locked`. At 20 concurrent buyers that budget
is already exhausted for 4 of them: the shopper gets a 500, not "out of stock".

## Table 2 — MySQL (build `repo13`, MariaDB 10.11.20)

| Scenario | Concurrency | Throughput | p95 | Outcome | InnoDB row lock waits |
| --- | --- | --- | --- | --- | --- |
| Browse (list + show) | 1 | 2.12 req/s | 1.27 s | 0 failures | — |
| Browse | 8 | 2.91 req/s | 4.53 s | 0 failures | — |
| Browse ramp 10→150 | 150 | 2.66 req/s | **36.6 s** | **0 failures** | — |
| **20 buyers, one product** | 20 | — | 10.8 s | **20/20 created** | 8 waits · **72 ms** avg |
| **50 buyers, one product** | 50 | 1.78 orders/s | 16.0 s | **50/50 created** | **38 waits** · 60 ms avg |
| **50 buyers, 50 different products** | 50 | 1.89 orders/s | 18.6 s | **50/50 created** | **6 waits** · 41 ms avg |
| **100 buyers, one product** | 100 | 1.77 orders/s | 30.6 s | **100/100 created** | 76 waits · 59 ms avg |

`Innodb_deadlocks = 0` in every run.

### The difference the question is really about

| | one product | 50 products | ratio |
| --- | --- | --- | --- |
| SQLite throughput | 1.76 orders/s | 1.87 orders/s | 1.06× — no effect |
| SQLite failures | 5 of 50 | 6 of 50 | — |
| **MySQL row lock waits** | **38** | **6** | **6.3× fewer** |
| MySQL failures | 0 of 50 | 0 of 50 | — |

So on MySQL the row lock is real and measurable (38 buyers queued on the same
product, ~60 ms each, no deadlocks), and spreading the load removes 6.3× of it.
**But throughput did not move** (1.78 → 1.89 orders/s), because on this box the
bottleneck is PHP CPU, not the database. The lock cost is visible in the wait
counter and in p95, not in orders/sec — a real box with OPcache and 8–16 workers
would show it in throughput as well.

**Honest read of the ceiling:** 1.77–1.89 orders/s regardless of 20, 50 or 100
concurrent buyers means the limit is the 4 PHP workers on one core, not the
database. Latency absorbs the difference: p95 10.8 s → 16.0 s → 30.6 s.

## Rate limit (fixed in `repo12e`, measured here on `repo13`)

`AppServiceProvider` before the fix keyed anonymous API traffic on the IP alone at
60 requests/minute, and API routes carry no session, so the intended per-visitor
bucket silently collapsed to per-IP. In Egypt, where a carrier NAT puts thousands
of subscribers behind one address, that throttled whole networks.

Current code: `perMinute(1000)->by('ip:')` for everyone, plus `perMinute(60)` per
signed-in user and per session.

Measured on `repo13` + MySQL, from one IP:

| Test | Result |
| --- | --- |
| 75 anonymous calls, no cookie | **75 × 200**, zero 429 |
| 70 calls across 10 distinct cookie jars | **70 × 200**, zero 429 |

## What breaks first, in order (after the limiter fix)

1. **PHP CPU per request.** The real first wall: throughput is flat from 1 to 8 to
   150 concurrent browsers (~2–3 req/s) and p95 goes 0.5 s → 4.5 s → 36.6 s.
   Nothing errors; everything gets slow. On a production box OPcache removes most
   of this cost — **not measured here**.
2. **Order throughput ceiling (~1.8 orders/s on this box).** Same cause: 4 workers,
   one core, no OPcache.
3. **SQLite write serialization** — the moment there is any write concurrency,
   `database is locked` turns into user-facing 500s. Gone on MySQL.
4. **The hot row on MySQL** — measurable but not yet the top constraint at these
   levels: 38 waits, ~60 ms each, zero failures at 50 buyers.

## Capacity model (extrapolation, stated as such)

Measured per worker on this box: **0.45 orders/sec per PHP worker**
(1.8 orders/s ÷ 4 workers) and **0.6 read req/s per worker**.

```
orders/sec   ≈ workers × orders_per_worker_per_sec
concurrency  ≈ orders/sec × avg_order_latency_s          (Little's law)
```

With OPcache and 8–16 workers per vCPU, `orders_per_worker_per_sec` rises by an
**unmeasured** factor — do not quote a multiple for it.

| Concurrent buyers | Required structure | Notes |
| --- | --- | --- |
| ≤ 20 | one box, 4 workers | current design; SQLite loses ~20% of orders here, MySQL loses none |
| 20–200 | **MySQL**, 8–16 fpm workers, **OPcache**, Redis for session+cache+queue | measured on MySQL: zero failures at 100 buyers, p95 30 s — slow but correct |
| 200–2 000 | 2–4 app boxes behind a load balancer, MySQL primary + 1 read replica, Redis, queue workers for fulfilment | sessions in Redis so no sticky routing is needed |
| 2 000–10 000 | 8–20 app boxes, MySQL primary + 2–3 replicas, stock counter in Redis with a reservation queue, order writes queued | the `product_codes` row lock is what must go |
| 10 000 buyers at once | as above **plus** a reservation table (or Redis decrement + async code assignment) so no request holds a row lock on the product for the length of a checkout | this is the architectural change the question is about |

### The architectural change

A purchase today holds locks on `product_codes` rows for the whole transaction:
price lookup, currency conversion, discount resolution, order insert, item inserts,
code update. Two standard fixes, in order of effort:

1. **Short lock + reservation row.** Insert a `stock_reservations(product_id,
   quantity)` row and commit, then assign codes in a queue worker. The lock covers
   one INSERT instead of a whole checkout.
2. **Redis counter + queue.** `DECRBY stock:{product}` decides the winner in
   memory; the database records the result. The only option that keeps 10 000
   concurrent buyers of one product from queueing at all.

## What does not need doing now

- Read replicas, sharding, microservices — pointless below ~2 000 concurrent.
- CDN — helps page weight, not checkout throughput.
- Redis catalogue cache — the catalogue read is already ~2 queries; fix PHP CPU
  (OPcache) first, it is worth more.
- Rewriting the order flow — the conditional `UPDATE` in `StockClaimer::claim()`
  is correct and prevents double-selling. Keep it.

## What was not measured (state this to whoever reads the numbers)

- **OPcache effect.** No OPcache in the available PHP build. All throughput numbers
  are a floor.
- **Beyond 100 concurrent buyers on MySQL.** 100 buyers took 56 s of wall time on
  this box; the run budget ran out before larger levels.
- **Lock wait at the statement level.** The counters used are
  `Innodb_row_lock_waits` and `Innodb_row_lock_time_avg` (global, cumulative).
- **The test suite.** I tried to install the dev dependencies to run it on MySQL.
  The packages downloaded, but `composer dump-autoload` kept failing with
  `file_get_contents(): Read of N bytes failed with errno=5 I/O error` on this
  sandbox's filesystem, so PHPUnit's classes never made it into the autoloader and
  the suite did not run. **No test run backs these numbers.** No application code
  was changed by this work — the only schema change is the index migration that was
  already in the repo.
- **MySQL migrations:** `php artisan migrate:fresh --seed` on a clean MariaDB
  10.11.20 database passes end to end in **8 s**, all migrations, 262 products /
  2 096 codes / 2 users seeded. No SQLite-specific statement broke.

## Reproducing

```bash
# SQLite
DB_CONNECTION=sqlite php artisan migrate --seed
PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8123 -t public server-router.php
k6 run -e MODE=browse -e VUS=8 load/fixed.js
k6 run -e VUS=50 -e PID=1 load/hotrow.js      # hot row, distinct buyers

# MySQL
DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=topup \
  DB_USERNAME=root DB_PASSWORD= php artisan migrate:fresh --seed
```

The hot-row result is read from the database, not from k6:
`SHOW GLOBAL STATUS LIKE 'Innodb_row_lock_waits';`
