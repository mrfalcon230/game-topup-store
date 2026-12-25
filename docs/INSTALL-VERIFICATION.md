# What was actually exercised, and what was not

Last run: 25 December 2026, on the project archive at commit `a5e430b`.

## Environment

- PHP 8.4.23 (static build from `dl.static-php.dev`, no root): `intl`, `gd`,
  `bcmath`, `zip`, `pdo_sqlite`, `pdo_mysql`, `pdo_pgsql`, `mbstring`, `openssl`,
  `fileinfo`, `curl`.
- Laravel 12.78.0, a full `composer install` (83 packages).
- PHP's built-in server, document root `public/`.
- Database: SQLite.

## Method

A clean copy (empty folder, no `.env`, no `database.sqlite`), and the whole
install inside an isolated network namespace: only loopback, with two control
checks before each step (`curl https://example.com` failed, `getent hosts
packagist.org` failed). So no internet and no DNS from unpacking until the store
opened.

## Result: 30 checks, 30 passed

| # | Check | Result |
| --- | --- | --- |
| 30 | The whole install without internet (two control checks) | pass |
| 1 | `/install` opens and shows the requirements table | pass |
| 1 | Every required item is green | pass |
| 1 | `.env` is created on the first visit (from `.env.example`) | pass |
| 2 | The database page carries a CSRF token | pass |
| 2 | MySQL on a closed port returns the engine's own message | pass |
| 2 | The password never comes back in any message | pass |
| 2 | A wrong SQLite path returns a message that says why | pass |
| 3 | Saving the database writes `.env` and moves to step 3 | pass |
| 3 | The `.env` page shows the keys that were written | pass |
| 3 | `APP_KEY` is on the page | pass |
| 3 | `APP_KEY=base64:...` is on disk | pass |
| 3 | `APP_ENV=local` (payments are still demo, so the app refuses production) | pass |
| 4 | Migrations plus a catalogue of 262 products | pass |
| 4 | The migration output is shown to the user | pass |
| 4 | Running the step again does not duplicate the catalogue | pass |
| 5 | The password `123456` is rejected | pass |
| 5 | The admin account is created and signs in | pass |
| 5 | The same email again: no second admin | pass |
| 6 | The store settings form | pass |
| 6 | Saving the settings | pass |
| 7 | `storage/app/installed.lock` is written | pass |
| 7 | The done page says the installer locked itself | pass |
| 7 | A new visitor on `/install` gets 404 | pass |
| 7 | A new visitor on `/install/database` gets 404 | pass |
| — | Home page 200 | pass |
| — | Product page 200 | pass |
| — | `/.env` returns 404 | pass |
| — | `/../.env` returns 404 | pass |
| — | Admin sign-in accepted and `/admin` returns 200 | pass |

## Checkout: the lines really reach the server

Admin sign-in → `/checkout` → POST with the cart
`[{"product_id":1,"quantity":1},{"product_id":2,"quantity":2}]`:

```
POST #1                                 302 -> /orders/ORD-IGQPCYTM5R
orders        1 row    ORD-IGQPCYTM5R   pending   total_minor=12500
order_items   2 rows
              PlayStation 25   qty 1   unit 2500   line 2500
              PlayStation 50   qty 2   unit 5000   line 10000
order page                              200
```

The total 12500 = 2500 + 10000, so the lines were priced one by one from the
database, not from the form.

Replay protection:

- A second POST with the same `checkout_key`: 302 back to `/checkout`, and the
  order count stayed **1**.
- A POST with no `checkout_key` at all: 302 back to `/checkout`, and the order
  count stayed **1**.

## What was not exercised

1. **MySQL/MariaDB/Postgres on a real server.** There is no database server in
   the run environment, so the whole install ran on SQLite. The MySQL/Postgres
   path is written and its messages exist, but it did not run against a server.
2. **`install.sh` on a real server.** It passed `bash -n` and ran in `--dry-run`
   only.
3. **`.htaccess` on Apache.** I confirmed `.env` is not inside `public/` and that
   `/.env` and `/../.env` return 404 with the root on `public/`. The Apache
   protection for a root on the project folder is written, not tried.
4. **`TRUSTED_PROXIES` behind Cloudflare.**
5. **The queue worker under systemd.**
6. **Uploading a logo from the form.**
7. **Buying from a real browser.** The POST above imitates what `cart.js` sends.
   The form itself has `data-checkout-items-field` and is filled by the script,
   and that was not tried in a browser.

## Things that had to change for the installer to work on this build

- **`role` is not mass-assignable** (a security change in the project):
  `User::create(['role' => ...])` now drops the role silently, so the admin was
  being created as `customer` and `/admin` answered 403. The installer now
  creates the row and then calls `forceFill(['role' => Admin])->save()`.
- **The app refuses to boot in production** when the payment gateway is
  `fakegateway`, when `APP_KEY` is the published key, or when `TRUSTED_PROXIES`
  is empty. Laravel defaults to `production` when there is no `.env`, so a clean
  copy answered 500 before the installer could open. The fix: as soon as
  `bootstrap/app.php` loads, if there is no `.env` and no `installed.lock`, copy
  `.env.example`.
- The installer writes `APP_ENV=production` only when those three conditions
  hold. Otherwise it leaves `local` and step 3 and the done page say exactly what
  is missing.
- `MaintenanceMode` threw before the first migration (no `settings` table), so
  every page on a clean copy was a 500. It now lets the request through when the
  table is absent.
- `.env.example` has `SESSION_SECURE_COOKIE=false` with a note to switch it to
  `true` on HTTPS (the installer decides it from the request type).
