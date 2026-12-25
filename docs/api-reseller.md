# Partner and reseller API

Everything a partner needs to read the catalog, keep it in sync and place orders
paid from a store balance. The machine-readable reference is `docs/openapi.yaml`
and it is served, rendered, at **`/api/docs`** (the page loads Swagger UI from
this server, so it opens without an internet connection).

---

## 1. Get a key

An account becomes a reseller the moment it holds an API key — there is no
separate account type. A customer, a partner and the store owner all sign in the
same way; what changes is what the key is allowed to do.

An admin issues the first key from `POST /api/v1/admin/api-keys`. After that the
account manages its own keys through `/reseller/keys` (see §6).

```bash
curl -X POST https://your-store.example/api/v1/admin/api-keys \
  -H "Authorization: Bearer <admin token>" \
  -H "Content-Type: application/json" \
  -d '{
        "name": "Partner portal",
        "user_id": 42,
        "scopes": ["catalog:read", "prices:read", "orders:read", "orders:write", "keys:manage"],
        "rate_limit_per_minute": 300
      }'
```

```json
{
  "key": { "id": 7, "prefix": "top_9Xa2…", "scopes": ["catalog:read", "…"], "rate_limit_per_minute": 300 },
  "plain_key": "top_9Xa2c9b0…",
  "message": "Save this key — it will not be shown again."
}
```

**The plain key is shown once.** Only its SHA-256 hash is stored, so it can never
be recovered — if it is lost, rotate it.

### Scopes

| Scope | Allows |
| --- | --- |
| `catalog:read` | categories, products, changes |
| `stock:read` | stock levels |
| `prices:read` | the prices endpoint |
| `orders:read` | balance, statement, own orders |
| `orders:write` | placing orders |
| `webhooks:manage` | webhook endpoints |
| `keys:manage` | managing own keys |

A key can only create keys with scopes it already holds.

---

## 2. Authenticate

```bash
curl https://your-store.example/api/v1/catalog/products \
  -H "X-Api-Key: top_9Xa2c9b0…"
```

`Authorization: Bearer top_…` works too. Each key has its own rate limit; the
response carries the usual `X-RateLimit-Limit` / `X-RateLimit-Remaining` headers
and a `429` with `{"code": "rate_limited"}` when the bucket is empty.

| Status | Body `code` | Meaning |
| --- | --- | --- |
| 401 | — | no key, or the key is wrong/revoked |
| 403 | `missing_scope` | the key lacks the scope this endpoint needs |
| 429 | `rate_limited` | over the key's per-minute limit |

---

## 3. Read the catalog

```bash
curl "$BASE/catalog/products?per_page=50&platform=PlayStation" -H "X-Api-Key: $KEY"
```

Every product comes back priced in **all enabled currencies**, already converted
and rounded to that currency's own decimal count (2 for EGP, SAR, USD; 3 for
KWD, BHD, OMR):

```json
{
  "data": [{
    "id": 12,
    "sku": "PSN-EG-100",
    "name": "PlayStation Store EG 100",
    "price_minor": 10000,
    "currency": "EGP",
    "prices": [
      { "currency": "EGP", "amount_minor": 10000, "decimals": 2, "formatted": "100.00 EGP" },
      { "currency": "KWD", "amount_minor": 620,   "decimals": 3, "formatted": "0.620 KWD" }
    ],
    "images": {
      "thumb":  { "url": "https://…/thumb-…png",  "width": 200, "height": 200, "size_bytes": 8211 },
      "medium": { "url": "https://…/medium-…png", "width": 600, "height": 600, "size_bytes": 41230 },
      "full":   { "url": "https://…/full-…png",   "width": 1200, "height": 1200, "size_bytes": 180044 }
    }
  }],
  "links": { "next": "…" },
  "meta":  { "next_cursor": "…" }
}
```

Money is always an integer in the currency's minor unit — never a float. Image
URLs are absolute, need no cookies, and come with the numbers a `srcset` needs.

---

## 4. Keep it in sync

Two mechanisms, both fed by the same change log:

**Pull** — the delta feed:

```bash
curl "$BASE/catalog/changes?since=2026-12-01T00:00:00Z&types=price,stock" -H "X-Api-Key: $KEY"
```

`meta.next_since` is what to send the next time. Each row says what changed
(`type`, `action`, `subject_id`) and carries the new values in `payload`.

**Push** — webhooks:

```bash
curl -X POST "$BASE/reseller/webhooks" -H "X-Api-Key: $KEY" -H "Content-Type: application/json" \
  -d '{"url":"https://partner.example/hooks/topup","events":["price.updated","stock.updated"]}'
```

The response contains the signing secret **once**. Every delivery is a `POST`
with:

```
X-Event: price.updated
X-Signature: <hex HMAC-SHA256 of the raw request body, keyed with the secret>
```

Verify by computing the HMAC over the **raw body bytes** before parsing JSON.
Retries: 5 attempts with 5/15/60/180/900 second backoff. Every attempt is
recorded, and `GET /reseller/webhooks` lists the endpoints with their delivery
count.

---

## 5. Place an order from the balance

```bash
curl -X POST "$BASE/reseller/orders" \
  -H "X-Api-Key: $KEY" \
  -H "Idempotency-Key: 4f1c2b9e-…" \
  -H "Content-Type: application/json" \
  -d '{"items":[{"product_id":12,"quantity":2}]}'
```

The order, its stock reservation and the wallet charge happen in **one database
transaction**. Either the codes are yours and the balance moved, or nothing
happened at all.

- `201` — created and paid; the body carries the order and the new balance.
- `402` — `{"code":"insufficient_balance","available_minor":5000,"currency":"EGP"}`.
  No order was created, no stock was held, no money moved.
- `422` — validation, including out of stock.

**Retries are safe.** Send the same `Idempotency-Key` with the same body and you
get the first response back (`Idempotent-Replay: true`) without a second charge.

Balance and statement:

```bash
curl "$BASE/reseller/balance"      -H "X-Api-Key: $KEY"
curl "$BASE/reseller/transactions" -H "X-Api-Key: $KEY"
```

`available_minor` is spendable now; `reserved_minor` is the value of orders still
in flight. Cancelling an order returns the money to the wallet automatically.

---

## 6. Manage your own keys

```bash
curl "$BASE/reseller/keys"                        -H "X-Api-Key: $KEY"   # prefix, scopes, last use + IP
curl -X POST "$BASE/reseller/keys" -H "X-Api-Key: $KEY" -d '{"name":"CI","scopes":["catalog:read"]}'
curl -X POST "$BASE/reseller/keys/7/rotate"       -H "X-Api-Key: $KEY"   # old key dies instantly
curl -X DELETE "$BASE/reseller/keys/7"            -H "X-Api-Key: $KEY"
```

At most **5 active keys** per account. `last_used_ip` shows where a key was last
used, which is how you notice a leaked one.

---

## 7. Errors

Every error is JSON with a stable `code`:

```json
{ "message": "…", "code": "missing_scope", "required_scope": "prices:read" }
```

| Code | Status |
| --- | --- |
| `missing_key` / invalid key | 401 |
| `missing_scope` | 403 |
| `scope_escalation` | 403 |
| `insufficient_balance` | 402 |
| `rate_limited` | 429 |

---

## 8. Try it locally

```bash
php artisan serve
php artisan tinker   # or: php artisan db:seed
# open http://localhost:8000/api/docs
```
