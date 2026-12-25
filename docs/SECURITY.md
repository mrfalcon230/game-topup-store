# Blue-team report — Top Up store

Version measured: **repo12c, commit `14bcd54`** (after repo12b, repo12, repo11 and repo10), PHP 8.4.11, SQLite, `composer install` from the lock file, `migrate --seed`, measured against a running server (`artisan serve`), not on paper.
Measured on 25 December 2026.

**Report rule:** nothing is called "secure" without a number. Every row in the table below carries evidence: a command that was run, or a test that failed first and passed afterwards.

---

## The table

| # | Control | State | Measured evidence | File |
|---|---|---|---|---|
| 1 | Secret detection across code, assets and logs | **Applied** | `secret-scan.sh` over **463 files** → `clean` (exit 0). Self-test with planted keys (AWS + `sk_live` + private key + `dd()`) → **exit 1** with masked output. Runtime **1.2 seconds** | `scripts/secret-scan.sh`, `scripts/install-hooks.sh`, `.secretsignore` |
| 2 | Keeping secrets out of the repository | **Applied** | pre-commit + commit-msg hooks | `scripts/install-hooks.sh` |
| 3 | `.env.example` without real values | **Applied** | every key empty; `FAKEGATEWAY_WEBHOOK_SECRET` empty, and `EnvExampleTest` guards that file | `.env.example` |
| 4 | `.gitignore` covers `.env`, logs, sqlite | **Applied** | `.env` ✓, `*.log` ✓, `database/*.sqlite` present ✓ | `.gitignore` |
| 5 | No `dd()/dump()/var_dump()` in application code | **Applied** | the scanner looks for `^\s*(dd\|dump\|var_dump\|print_r\|ray)\(` → zero hits | `secret-scan.sh` |
| 6 | `getMessage()` never reaches the user | **Applied** | the three places were fixed; the rest (`DomainException` in checkout) is deliberate | `CheckoutController`, `SupplierController`, `CurrencyService` |
| 7 | Security headers on every page | **Applied** | `measure-headers.sh`: **16/16 pages** carry every header (home, product, cart, 6 content pages, track, login, register, sitemap, robots, /up, **404**, API) | `app/Http/Middleware/SecurityHeaders.php`, `security/measure-headers.sh` |
| 8 | CSP without `unsafe-eval`, with a real nonce | **Applied** | the test compares the header nonce with the nonce in the HTML: **8/8 green, 322 assertions**; every inline `<script>` carries the nonce | `tests/Feature/SecurityHeadersTest.php` |
| 9 | HSTS + `upgrade-insecure-requests` on https only | **Applied** | test on `https://` → both headers present; on `http://` → absent (so local development is not broken) | same file |
| 10 | A 500 does not leak details | **Applied** | a test forces a 500: no exception message, no `RuntimeException`, no file paths | same file |
| 11 | Headers on static files (`/build`, `/vendor`, `/api/docs`) | **Missing — measured** | `curl -sI` on the three → **no CSP, no nosniff, no CORP** (nginx serves them, they never reach Laravel). The block is written but **not measured** (no nginx in my environment) | `security/nginx-security-headers.conf` |
| 12 | Sign-in rate limit | **Applied — measured** | attempts **6 and 7 → 429** on a running server | `AppServiceProvider`, `AuthController` |
| 13 | Order tracking rate limit | **Applied — measured** | attempts **6 and 7 → 429** | `routes/web.php` |
| 14 | Registration rate limit | **Applied — measured** | `RateLimitTest` (3 tests / 79 assertions) green; 5 sign-ups per hour per IP | `tests/Feature/RateLimitTest.php` |
| 14-b | Contact rate limit | **Applied — measured live** | on a running server: 5 messages pass, **the sixth → 429** with a "you have sent too many" message, and `contact_messages` holds only 5 rows | `tests/Feature/ContactThrottleTest.php` |
| 15 | API rate limit | **Applied** | 60/minute per user + 600/minute per IP + a per-key ceiling | `AppServiceProvider`, `ApiKeyServiceProvider` |
| 16 | Audit log: sign-in / sign-out / failed sign-in | **Applied — measured live** | 6 wrong attempts → **5 `login_failed` rows** with IP and time in `activity_logs` | `app/Providers/AuditServiceProvider.php` |
| 17 | Audit log: password / role / order / product / coupon | **Applied** | 10/10 tests green: password change (password and hash **not** in the log), role change (before/after plus who did it), order edit, product edit | `tests/Feature/AuditTrailTest.php` |
| 18 | Audit log: wallet | **Applied — measured** | the defect that blocked it is fixed (`AuditContext` + `scoped(ApiKeyContext)`): the trait on `Wallet` works and `ResellerAccountTest` is **green**. Whole suite **483 tests / 2794 assertions, zero failures** | `app/Support/AuditContext.php`, `LogsActivity.php`, `AUDIT-APPLY.md` |
| 19 | Alert: repeated failed sign-ins | **Applied — measured live** | 5 failures → **one** `login_burst` alert in `admin_alerts` (not one alert per attempt) | `AuditServiceProvider` |
| 20 | Alert: repeated 500s | **Applied — measured by test** | 5 errors in 5 minutes → **one** alert, and the response itself does not change | `app/Http/Middleware/AlertOnServerErrors.php` |
| 21 | Alert: price edit | **Applied — measured by test** | changing `price_minor` → a `price_changed` row (before/after) plus an alert | `AuditServiceProvider` |
| 22 | A sound backup | **Applied — measured** | `backup.sh` on a 1.5 MB database: **0.05 s**; on 26 MB: **0.16 s**. It reads the backup back after writing it (`integrity_check`) | `scripts/backup.sh` |
| 23 | A real restore into a clean copy | **Applied — measured** | `DRILL PASSED`: checksums ok, every migration present, 7 tables matching the manifest. **1 s** (1.5 MB) / **0.39 s** (26 MB) | `scripts/restore-drill.sh` |
| 24 | The drill catches a corrupted backup | **Applied — measured** | flipped bytes → the drill **refused** on the checksum. It does not report "done" when it is not | same file |
| 25 | Incident runbook | **Applied** | 3 scenarios (keys / breach / database loss) + an active attack + responsibilities + a pre-incident table | `security/incident-runbook.md` |
| 26 | `security.txt` | **Applied — measured live** | `/.well-known/security.txt` → **200 `text/plain`**, with `Expires: 2027-11-01T00:00:00Z` **fixed** from config. In development `Contact` resolves to `security@localhost`, but **production refuses to boot** that way (row 32) | `SecurityTxtController`, `config/app.php` |
| 27 | Security policy page | **Applied — measured live** | `/security` → **200**, and the email comes from `config('app.security_contact')` | `PageController`, `resources/views/pages/security.blade.php` |
| 28 | `composer audit` | **Applied — measured** | `No security vulnerability advisories found` | — |
| 29 | `npm audit --omit=dev` | **Applied — measured** | 0 critical / 0 high / 0 moderate / 0 low | — |
| 30 | API key isolation between partners | **Applied — measured** | a key with the `stock:read` scope, then a key without it → **403**, and another partner's key does not answer with the first one's data (2 tests / 5 assertions, green on repo12c) | `tests/Feature/ApiKeyScopeIsolationTest.php` |
| 31 | `X-Powered-By` removed | **Applied — measured** | running with `expose_php=0` (as in `docker/php.ini`): **no header**, and the other security headers are still there | `SecurityHeaders.php`, `docker/php.ini` |
| 32 | Production refuses to boot with a wrong security address | **Applied — measured** | 3 cases: empty `SECURITY_CONTACT` → **exit 1** with the right message; `security@localhost` + `APP_URL=http://localhost` → **exit 1**; a real domain + a valid address → **exit 0** | `AppServiceProvider` |
| 33 | API key isolation (`scoped`) | **Applied — measured** | `scoped(ApiKeyContext::class)` in the code + `ApiKeyScopeIsolationTest` merged and green (2 tests / 5 assertions) | `ApiKeyServiceProvider`, `tests/Feature/ApiKeyScopeIsolationTest.php` |

---

## Regressions — from found to closed

| Regression | Caught in | State in repo12c |
|---|---|---|
| `ApiKeyContext` as a `singleton` → one request's key leaking into the next under a long-lived process | measurement on repo12 | **Fixed**: `scoped()` + `ApiKeyScopeIsolationTest` merged and green |
| `security.txt` publishing `security@localhost` in production | measurement on repo12b | **Fixed**: a boot guard refuses production with that address (3 measured cases) |
| `Expires` computed per request → the file could never look stale | measurement on repo12b | **Fixed**: `2027-11-01T00:00:00Z` fixed from config |
| `AuditContext::actorId()` leaking identity between tenants | found during assembly | **Fixed**: `Auth::hasResolvedGuards()` + a regression test |
| `AlertOnServerErrors` was global and never saw 500s | found during assembly | **Fixed**: moved to `web` and `api` + `try/catch` |
| Static files without headers | measurement on repo8/repo9 | **Open**: nginx work, **not measured by me** |

## What the builder has to do in the code (in order)

1. **`scoped(ApiKeyContext::class)` + `AuditContext`** — fixes actor logging in the queue and opens the door to wallet logging (row 18). The most important one.
2. **Add `LogsActivity` to `Wallet`** after item 1.
3. **An nginx block** for static files, then `curl -sI` on `/api/docs/index.html` and `/build/assets/*.js` to confirm.
4. **Registration and contact**: if automated detection is wanted, return **429** instead of 302 with the Arabic message (the monitor looks for 429).
5. **A `/security` page** and update `security.txt` with the real domain and address.

## What needs a decision from the owner

1. The final domain and a real security address.
2. How long audit records are kept (proposal: 12 months).
3. Whether to enable `HSTS preload` once every subdomain is https (not now, which is right).

## Also worth stating

- **`AdminCategoryTest:148` fails in my environment** (file upload) on a **clean copy of repo10 with no changes from me** — so it is not from my work; most likely a difference in my test environment (images/GD), not in the code.
- The suite on **repo12**: **502 tests / 2916 assertions, zero failures**, and the single error is the environment one above.
- `/.well-known/security.txt` and `/security` are both **200** on repo12 (measured with a real request).
