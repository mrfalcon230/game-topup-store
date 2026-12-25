# Load and concurrency scripts

Two small Node scripts, no dependencies.

## Throughput / latency

```bash
node load/http-load.mjs http://127.0.0.1:8000 '/,/api/v1/products,/products/1' 20 10
#                        base-url            paths                       clients seconds
```

Prints `rps`, `p50`, `p95`, `p99`, `max` and the status histogram per path.

## Stock race

Fires N simultaneous `POST /api/v1/orders` for the same product with different
`Idempotency-Key`s and reports how many were accepted, how many were refused for
stock, and how many errored.

```bash
node load/stock-race.mjs http://127.0.0.1:8000 40
```

The invariant to check afterwards:

```sql
select status, count(*) from product_codes group by status;
```

`reserved + sold` must never exceed the codes that existed for that product.
