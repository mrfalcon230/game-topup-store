# Security review

Audit done on 2026-12-24 against the running app (live HTTP probes) and pinned by
`tests/Feature/SecurityTest.php`. Every finding below has the probe that found it
and the test that keeps it fixed.

## Findings that were fixed

### 1. No browser security headers

- **Probe:** `curl -D - -o /dev/null / | grep -ciE 'x-frame-options|content-security-policy|x-content-type-options|referrer-policy'` → **0**
- **Risk:** clickjacking, MIME sniffing, referrer leakage.
- **Fix:** `App\Http\Middleware\SecurityHeaders` on every response.
- **After:** the same probe returns **4** (`X-Frame-Options: DENY`,
  `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Content-Security-Policy`
  with `default-src 'self'`, `frame-ancestors 'none'`, `base-uri 'self'`).
- **Test:** `responses_carry_the_security_headers`.

### 2. CSV import accepted a PHP file

- **Probe:** upload a file containing `<?php system("id"); ?>` with a `.csv` name
  → accepted (the `mimes:csv,txt` rule matches by sniffed text MIME, not by
  content).
- **Risk:** the upload was parsed and never executed or stored, so this was
  defence-in-depth rather than an exploit — but "a text file that starts with
  `<?php`" has no business being imported as a code list.
- **Fix:** `mimetypes:text/plain,text/csv,application/csv`, an explicit content
  check that rejects `<?` and NUL bytes, and a 5 000-line cap. The upload is
  still never written to disk.
- **Test:** `the_csv_import_refuses_a_php_payload_and_oversized_files` (also
  asserts a valid CSV still imports).

## Verified safe, with the test that proves it

| Attack | What was tried | Result | Test |
| --- | --- | --- | --- |
| SQL injection | `?q=' OR 1=1--` on the storefront and the API | 0 products returned, no error — query builder binds every parameter | `sql_injection_in_the_search_box_is_not_executed` |
| Stored XSS | product named `<script>alert(1)</script>` | rendered as `&lt;script&gt;…`, never executable | `a_product_name_cannot_inject_script_into_the_page` |
| CSRF | `POST /login` without a token | **419** live; `ValidateCsrfToken` confirmed in the `web` group | `the_web_group_still_verifies_csrf_tokens` |
| IDOR (web) | customer opens another customer's order URL | **403** | `a_customer_cannot_read_or_cancel_another_customers_order` |
| IDOR (API) | customer reads/cancels another's order | **403** via `OrderPolicy` | same |
| Mass assignment | `POST /orders` with `status` and `total_minor` in the body | ignored; order stays `pending` at the server-computed price | `a_client_cannot_set_the_order_status_or_total` |
| Credential leak | `GET /auth/me` | no `password`, no `remember_token` in the payload | `passwords_are_never_serialised` |
| Code leak (API) | product payload with a real code in inventory | code value absent from the JSON | `redeemable_codes_are_not_exposed_by_the_public_api` |
| Code leak (web) | a second customer opens the buyer's order page | **403**; only the buyer sees the codes | `only_the_buyer_sees_their_codes` |
| Session fixation | session id before and after login | id is regenerated on login | `the_session_id_changes_on_login` |
| Brute force | 6 login attempts in a minute from one IP | 6th returns **429** | `login_attempts_are_throttled_per_ip` |
| Inventory race | 20/40/60 simultaneous checkouts | 0 errors, 0 oversell (see `load-testing.md`) | `InventoryReservationTest` |

## Design-level protections

- Payment state only changes from a signed webhook (HMAC-SHA256 over the raw
  body, `hash_equals`) or an explicit admin action — never from a client field.
- Every admin route is behind `auth` **and** `admin`; every order read/write is
  behind `OrderPolicy`.
- Codes are `$hidden` on the model, so no accidental `toArray()` can leak them.
- Money is integer minor units end to end; no float rounding bugs.
- Secrets come from the environment; `.env` is git-ignored and `.env.example`
  carries placeholders only.

## Known gaps (deliberately not hidden)

1. **CSP still allows `'unsafe-eval'`** because Alpine evaluates expressions at
   runtime. Adopting Alpine's CSP build removes the need and tightens the header.
2. **No 2FA on admin accounts.** Fine for a portfolio build, not for production
   with real money.
3. **No audit log** of admin actions yet (who changed which price, who confirmed
   which payment).
4. **File uploads** are limited to the CSV import; there is no image upload
   surface yet, so no image validation to review.
5. **SQLite in development** serialises writers; production must run MySQL or
   Postgres (see `system-design.md` §6).
