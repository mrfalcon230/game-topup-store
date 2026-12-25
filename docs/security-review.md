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

## Second review, 2026-12-24: six findings

### S1. The web login form had no throttle

- **Was:** `POST /login` sat behind `guest` only. The API was limited (5/min per
  IP) but the same form signs an admin in, so the panel could be guessed at.
- **Fix:** `Web\AuthController` counts attempts itself, keyed on address **and**
  email (5 tries, 15 minute window) with a wider 25-per-window ceiling per
  address so one address cannot walk a list of emails. The window is the
  temporary lock; a successful sign-in clears the counter.
- **Tests:** `the_web_login_refuses_a_sixth_attempt`,
  `a_locked_web_login_refuses_even_the_right_password`,
  `a_successful_web_login_clears_the_counter`,
  `the_login_limit_is_per_address_and_email_not_global`.

### S2. The second factor had no limit

- **Was:** a six digit code with a ±30 second window and unlimited tries.
- **Fix:** 5 tries per user and address on both the sign-in step and enrolment
  confirmation, then a 15 minute lock.
- **Tests:** `the_second_factor_refuses_a_sixth_code`,
  `a_correct_code_still_signs_in_before_the_limit`.

### S3. The reseller webhook URL was an SSRF door

- **Was:** any URL was accepted and posted to from the server, and the answer
  came back to the reseller as `last_status`.
- **Fix:** `App\Support\WebhookUrlGuard`: https only, no credentials in the
  URL, private and reserved ranges refused, the host resolved again immediately
  before every send, redirects never followed (a 3xx is a recorded failure).
- **Tests:** `a_webhook_cannot_point_at_the_servers_own_network`,
  `a_name_that_resolves_inward_is_refused_at_send_time`,
  `a_literal_internal_address_is_never_called_even_if_it_is_in_the_database`,
  `a_redirect_from_the_endpoint_is_not_followed`,
  `a_public_https_endpoint_is_still_accepted`.

### S4. Unvalidated input answered 500 instead of 422

- **Was:** `per_page` was cast (`min((int) 'abc', 50)`), so `abc` or `-5`
  reached the database as a broken LIMIT; the web checkout passed the cart JSON
  straight to `limit($line['quantity'])`.
- **Fix:** `App\Support\PageSize` on every list endpoint (422 with a message),
  the web cart validated line by line, and `OrderService` refuses a quantity
  outside 1–10 whatever called it.
- **Tests:** `a_broken_per_page_is_a_validation_error_not_a_crash`,
  `a_broken_per_page_is_refused_on_the_partner_api_too`,
  `a_negative_quantity_in_the_web_cart_is_refused_before_stock`,
  `a_negative_quantity_on_the_api_is_a_validation_error`.

### S5. `'unsafe-eval'` in the CSP — **Resolved (2026-12-24)**

- **Was:** the header allowed `'unsafe-eval'` because Alpine compiles `x-data`
  expressions with the `Function` constructor at runtime.
- **Fix:** Alpine was removed. The cart and checkout panels are plain
  JavaScript in `resources/js/cart.js` and `resources/js/app.js`, so nothing on
  the site compiles code at runtime and `'unsafe-eval'` is gone from the header.
  Inline scripts stay forbidden.
- **Tests:** `the_csp_forbids_inline_scripts_and_frames`, and the storefront
  response is asserted not to contain `'unsafe-eval'`.

### S6. Report dates were parsed raw, with an open range

- **Fix:** `from`/`to` must be `Y-m-d`, `from` may not follow `to`, and a window
  longer than 366 days is refused.
- **Tests:** `a_report_window_must_be_a_date_and_must_be_bounded`,
  `a_normal_report_window_still_answers`.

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
| Brute force (API) | 6 login attempts in a minute from one IP | 6th returns **429** (`throttle:auth`, 5/min per IP) | `login_attempts_are_throttled_per_ip` |
| Brute force (web) | 6 attempts on the HTML login form, same address and email | 6th returns **429**; the window is 15 minutes, and the right password is refused too while it lasts | `the_web_login_refuses_a_sixth_attempt`, `a_locked_web_login_refuses_even_the_right_password` |
| Second factor | 6 wrong codes on the 2FA step | 6th returns **429** (5 tries, 15 minute lock) | `the_second_factor_refuses_a_sixth_code` |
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

1. ~~**CSP still allows `'unsafe-eval'`** because the bundled Alpine build
   evaluates `x-data` expressions at runtime.~~ **Resolved 2026-12-24:** Alpine
   was removed in favour of plain JavaScript, and the header no longer grants
   `'unsafe-eval'` (see S5).
2. **No rate limit on the CSV import** beyond the 5 000-line cap; the route is
   admin-only, so the blast radius is the shop owner's own session.
3. **No WAF or bot protection** in front of the login form; the per-address and
   per-email counters are the whole defence.
4. **SQLite in development** serialises writers; production must run MySQL or
   Postgres (see `system-design.md` §6).

Two-factor authentication, the admin activity log and validated image uploads
are in place and tested (`TwoFactorTest`, `ActivityLogTest`, `ProductImageTest`).
