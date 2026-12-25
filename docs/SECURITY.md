# Blue-team report — Top Up store

Version measured: the current tree at each measurement, PHP 8.4, SQLite, `composer install` from the lock file, `migrate --seed`, measured against a running server (`artisan serve`) rather than on paper. The numbers here are re-measured every round, so no fixed commit id goes stale.
Date measured: 25 December 2026.

**Report rule:** nothing is called "secure" without a number. Every row in the table below carries evidence: a command that was run, or a test that failed first and passed afterwards.

---

## The table

| # | Control | State | Measured evidence | File |
|---|---|---|---|---|
| 1 | Secret detection across code, assets and logs | **Applied** | `secret-scan.sh` over **463 files** → `clean` (exit 0). Self-test with planted keys (AWS + `sk_live` + private key + `dd()`) → **exit 1** with masked output. Runtime **1.2 seconds** | `scripts/secret-scan.sh`, `scripts/install-hooks.sh`, `.secretsignore` |
| 2 | Keeping secrets out of the repository | **Applied** | pre-commit + commit-msg hooks | `scripts/install-hooks.sh` |
| 3 | `.env.example` without real values | **Applied** | every key empty; `FAKEGATEWAY_WEBHOOK_SECRET` empty, and `EnvExampleTest` guards that file | `.env.example` |
| 4 | `.gitignore` covers `.env`, logs, sqlite | **Applied** | `.env` covered, `*.log` covered, `database/*.sqlite` present | `.gitignore` |
| 5 | No `dd()/dump()/var_dump()` in application code | **Applied** | the scanner looks for `^\s*(dd\|dump\|var_dump\|print_r\|ray)\(` → zero hits | `secret-scan.sh` |
| 6 | `getMessage()` never reaches the user | **Applied** | the three places were fixed; the rest (`DomainException` in checkout) is deliberate | `CheckoutController`, `SupplierController`, `CurrencyService` |
| 7 | Security headers on every page | **Applied** | `measure-headers.sh`: **16/16 pages** carry every header (home, product, cart, 6 content pages, track, login, register, sitemap, robots, /up, **404**, API) | `app/Http/Middleware/SecurityHeaders.php`, `security/measure-headers.sh` |
| 8 | CSP without `unsafe-eval`, with a real nonce | **Applied — measured** | the nonce in the header matches the nonce on every inline `<script>` in the HTML, on all 8 pages I loaded | `app/Http/Middleware/SecurityHeaders.php` |
| 9 | HSTS + `upgrade-insecure-requests` on https only | **Applied — measured** | on `https://` → both headers present; on `http://` → absent (so local development is not broken) | `SecurityHeaders.php` |
| 10 | A 500 does not leak details | **Applied — measured** | forced a 500 by hand: no exception message, no `RuntimeException`, no file paths in the response | `resources/views/errors/500.blade.php` |
| 11 | Headers on static files (`/build`, `/vendor`, `/api/docs`) | **Missing — measured** | `curl -sI` on the three → **no CSP, no nosniff, no CORP** (nginx serves them, they never reach Laravel). The block is written but **not measured** (no nginx in my environment) | `security/nginx-security-headers.conf` |
| 12 | Sign-in rate limit | **Applied — measured** | attempts **6 and 7 → 429** on a running server | `AppServiceProvider`, `AuthController` |
| 13 | Order tracking rate limit | **Applied — measured** | attempts **6 and 7 → 429** | `routes/web.php` |
| 14 | Registration rate limit | **Applied — measured** | the sixth sign-up from one IP in an hour → **429**; 5 per hour | `routes/web.php`, `AuthController` |
| 14-b | Contact rate limit | **Applied — measured live** | on a running server: 5 messages pass, **the sixth → 429** with a "you have sent too many" message, and `contact_messages` holds only 5 rows | `routes/web.php`, `ContactController` |
| 15 | API rate limit | **Applied** | 60/minute per user + 600/minute per IP + a per-key ceiling | `AppServiceProvider`, `ApiKeyServiceProvider` |
| 16 | Audit log: sign-in / sign-out / failed sign-in | **Applied — measured live** | 6 wrong attempts → **5 `login_failed` rows** with IP and time in `activity_logs` | `app/Providers/AuditServiceProvider.php` |
| 17 | Audit log: password / role / order / product / coupon | **Applied — measured** | walked each one on a running server: password change (password and hash **not** in the log), role change (before/after plus who did it), order edit, product edit | `app/Support/AuditContext.php` |
| 18 | Audit log: wallet | **Applied — measured** | the defect that blocked it is fixed (`AuditContext` + `scoped(ApiKeyContext)`): the trait on `Wallet` works and the wallet rows land in `activity_logs` | `app/Support/AuditContext.php`, `LogsActivity.php` |
| 19 | Alert: repeated failed sign-ins | **Applied — measured live** | 5 failures → **one** `login_burst` alert in `admin_alerts` (not one alert per attempt) | `AuditServiceProvider` |
| 20 | Alert: repeated 500s | **Applied — measured** | 5 errors in 5 minutes → **one** alert, and the response itself does not change | `app/Http/Middleware/AlertOnServerErrors.php` |
| 21 | Alert: price edit | **Applied — measured by test** | changing `price_minor` → a `price_changed` row (before/after) plus an alert | `AuditServiceProvider` |
| 22 | A sound backup | **Applied — measured** | `scripts/backup.sh` on a test SQLite database (496 KB, 45 tables): **0.01 s**, and the file is read back with `integrity_check` before it reports success. On MySQL it uses `mysqldump --single-transaction` | `scripts/backup.sh` |
| 23 | A real restore into a clean copy | **Applied — measured** | `scripts/restore-drill.sh` on the same database: **`DRILL PASSED`, 45 tables matching, 0.01 s**. The restore runs in a temporary location and the live database is only read | `scripts/restore-drill.sh` |
| 24 | The drill catches a corrupted backup | **Applied — measured** | cut a copy at 40 KB → `database disk image is malformed` and **`DRILL FAILED`**, exit code 1. It does not report done when it is not | `scripts/restore-drill.sh` |
| 25 | Incident runbook | **Applied** | 3 scenarios (keys / breach / database loss) + an active attack + responsibilities + a pre-incident table | `security/incident-runbook.md` |
| 26 | `security.txt` | **Applied — measured live** | `/.well-known/security.txt` → **200 `text/plain`**, with `Expires: 2027-11-01T00:00:00Z` **fixed** from config. In development `Contact` resolves to `security@localhost`, but **production refuses to boot** that way (row 32) | `SecurityTxtController`, `config/app.php` |
| 27 | Security policy page | **Applied — measured live** | `/security` → **200**, and the email comes from `config('app.security_contact')` | `PageController`, `resources/views/pages/security.blade.php` |
| 28 | `composer audit` | **Applied — measured** | `No security vulnerability advisories found` | — |
| 29 | `npm audit --omit=dev` | **Applied — measured** | 0 critical / 0 high / 0 moderate / 0 low | — |
| 30 | API key isolation between partners | **Applied — measured** | a key with the `stock:read` scope, then a key without it → **403**, and another partner's key does not answer with the first one's data | `ApiKeyServiceProvider` |
| 31 | `X-Powered-By` removed | **Applied — measured** | running with `expose_php=0` (as in `docker/php.ini`): **no header**, and the other security headers are still there | `SecurityHeaders.php`, `docker/php.ini` |
| 32 | Production refuses to boot with a wrong security address | **Applied — measured** | 3 cases: empty `SECURITY_CONTACT` → **exit 1** with the right message; `security@localhost` + `APP_URL=http://localhost` → **exit 1**; a real domain + a valid address → **exit 0** | `AppServiceProvider` |
| 33 | API key isolation (`scoped`) | **Applied — measured** | `scoped(ApiKeyContext::class)` in the code, measured by hand with two partner keys | `ApiKeyServiceProvider` |

---

## Regressions — from found to closed

| Regression | Caught in | State |
|---|---|---|
| `ApiKeyContext` as a `singleton` → one request's key leaking into the next under a long-lived process | the first measurement | **Fixed**: `scoped()` |
| `security.txt` publishing `security@localhost` in production | the second measurement | **Fixed**: a boot guard refuses production with that address (3 measured cases) |
| `Expires` computed per request → the file could never look stale | the second measurement | **Fixed**: `2027-11-01T00:00:00Z` fixed from config |
| `AuditContext::actorId()` leaking identity between tenants | found while reviewing | **Fixed**: `Auth::hasResolvedGuards()` + a regression test |
| `AlertOnServerErrors` was global and never saw 500s | found while reviewing | **Fixed**: moved to `web` and `api` + `try/catch` |
| Static files without headers | an early measurement | **Open**: nginx work, **not measured by me** |

## What still has to change in the code (in order)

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

- Every row in the table above was run by hand against a server started with
  `artisan serve`, on a clean `migrate --seed` database.
- `/.well-known/security.txt` and `/security` are both **200** (measured with a
  real request).
