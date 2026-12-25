# Deploying on shared hosting (cPanel)

No SSH, no composer, no `php artisan`. The installer runs the migrations and the
catalogue from the browser.

## 1. What the host has to give you

| Item | Value |
| --- | --- |
| PHP | 8.2 or newer (8.3 preferred) |
| Extensions | `pdo`, `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `gd`, `bcmath`, `intl`, `zip`, `curl` |
| Database | MySQL or MariaDB |
| Disk | 300 MB at least (project + catalogue) |

On cPanel: **Select PHP Version** → pick 8.3 → **Extensions** → tick the list
above. If one is missing, ask support; most hosts switch it on right away.

## 2. Uploading the files

1. In **File Manager**, upload `topup-store.zip` into the folder the project will
   live in (for example `/home/USER/topup`, not `public_html` itself).
2. **Extract** it.
3. The archive ships with `vendor/` and `public/build/` already built, so the host
   needs neither composer nor Node.

### Document root

Best case: point the domain or subdomain at `public/`.

**Domains → Manage → Document Root**, set `/home/USER/topup/public`.

If the host will not let you move the document root, leave it on the project
folder and rely on the `.htaccess` in the project root. It forwards requests to
`public/` and blocks `.env`, `app/` and `storage/`. Check that `mod_rewrite` is
on, and that `https://yourdomain.com/.env` answers 403 or 404 rather than the
file contents.

## 3. The database

From **MySQL Databases**:

1. **Create New Database**: `topup_store` (cPanel adds the account prefix, e.g.
   `user_topup_store`).
2. **Add New User**: a strong name and a strong password (use the cPanel
   generator).
3. **Add User To Database** → pick the user and the database → **All Privileges**.

Write these three down; the installer asks for them:

- the full database name with the prefix (`user_topup_store`)
- the full user name with the prefix (`user_topup`)
- the password

## 4. Permissions

In **File Manager**, right-click the folder → **Change Permissions**:

| Path | Mode |
| --- | --- |
| `storage` and everything inside it | 775 |
| `bootstrap/cache` | 775 |
| `database` (only if you use SQLite) | 775 |
| `.env` | 664 (600 after install, if the host allows it) |

If the files went up owned by `root` or by the wrong user, the installer says
"not writable" on the first step and prints the path and the command.

## 5. The installer

Open `https://yourdomain.com/install`.

1. **Requirements**: each line is a pass or a fail, and a failed line carries its
   fix.
2. **Database**: type MySQL, host `localhost`, port `3306`, and the name, user and
   password from the previous step. Press **Test connection** before you continue;
   a problem comes back as the engine's own message (wrong password, database
   missing, user not attached...).
3. **Writing `.env`**: written for you with a fresh `APP_KEY`. If the file is not
   there, the installer creates it from `.env.example`.
4. **Migrations and catalogue**: between a second and 30 seconds depending on the
   server. If the page dies halfway, open it again and press run; the lock stops
   it repeating.
5. **Admin account**: your email and password.
6. **Store settings**: name, currency, logo.
7. **Done**: the installer locks itself. Any later request to `/install` is a 404.

## 6. After the install

### Cron

cPanel → **Cron Jobs** → **Once Per Minute**:

```
cd /home/USER/topup && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1
```

(Change the path and the PHP binary to match your account. The binary is listed
under **Select PHP Version → Current PHP**.)

### SSL

cPanel → **SSL/TLS Status** → **Run AutoSSL**. When it finishes, set
`SESSION_SECURE_COOKIE=true` in `.env` and make sure `APP_URL` starts with
`https://`.

### The queue

Shared hosting has no systemd, so pick one:

- **cron every five minutes**: `php artisan queue:work --stop-when-empty --max-time=240`
- or set `QUEUE_CONNECTION=sync` in `.env` (everything runs inside the request;
  slower, but simpler).

## 7. Updating

1. Take a database backup from **phpMyAdmin → Export**.
2. Upload the new files over the old ones (except `.env` and `storage/app`).
3. In the browser: sign in as admin, and if the release carries migrations run
   them from the admin panel, or delete `storage/app/installed.lock`, open
   `/install` and walk to the migration step. Migrations never drop data, and the
   catalogue is not seeded twice.
4. Clear the cache: empty `storage/framework/views`.

## 8. Common problems

| What you see | Cause and fix |
| --- | --- |
| Blank page or 500 | Read `storage/logs/laravel.log`. Most often `storage` permissions. |
| 404 on every page except the home page | `mod_rewrite` is off, or `.htaccess` did not upload. |
| 419 Page Expired | `SESSION_SECURE_COOKIE=true` while the site is on http. Set it to `false`. |
| "storage is not writable" | `chmod 775 storage` from File Manager, and check the owner is the account user. |
| "Database does not exist" | The name is missing the account prefix. Copy it from MySQL Databases exactly. |
| The migration stops at `storage:link` | The host blocks symlinks. Images still work from the direct path; if not, ask support. |
