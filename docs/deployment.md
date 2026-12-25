# Deploying توب أب

The store is a Laravel 12 app. It wants MySQL 8 in production: SQLite has a
single writer, so two shoppers at the same second queue behind each other. It
deploys as one Docker service on Render (`render.yaml` + `Dockerfile` in the
repo root), and it can also be run by hand anywhere PHP 8.2+ is available.

## The one step people forget: build the assets

`public/build/` is committed, so a plain `git pull` already has working CSS and
JS. If you change anything under `resources/`, rebuild and commit it:

```bash
npm ci
npm run build
git add public/build && git commit -m "Rebuild assets"
```

Skipping this is the classic 500: Laravel reads `public/build/manifest.json`
through Vite, and a manifest that does not match the files on disk throws
`ViteManifestNotFoundException` on **every** page, admin included. The
Dockerfile builds the assets inside the image as a second line of defence, so a
container deploy survives a stale `public/build`.

## Render

1. Push the repository (Render deploys from GitHub).
2. Render → New → Blueprint → pick the repo. It reads `render.yaml`.
3. Set the two values Render cannot invent:
   - `ADMIN_EMAIL` — the owner's sign-in address.
   - `APP_URL` — the service URL, e.g. `https://topup-store.onrender.com`
     (the entrypoint falls back to `RENDER_EXTERNAL_URL` when this is empty).
4. `APP_KEY` and `ADMIN_PASSWORD` are `generateValue: true`: Render makes them
   once and keeps them. Read the admin password from the dashboard; it is never
   in the repo, a log or this document.
5. Deploy. First boot takes a minute: migrate, seed 277 products and the admin
   user, then cache config/routes/views.

Health check: `/up` answers 200 when the app is up.

### Why the database rebuilds on every deploy

The free plan has no persistent disk: the filesystem is thrown away between
releases, so `database/database.sqlite` starts empty each time. The entrypoint
handles it:

```sh
php artisan migrate --force
php artisan store:seeded || php artisan db:seed --force
```

`store:seeded` exits non-zero when the store is empty, so seeding happens once
per fresh disk and never twice on the same one. Orders and users created by real
visitors are lost on redeploy unless a disk is attached — attach one
(`/var/www/html/database`) and set `DB_DATABASE` if orders must survive.

## Running it by hand

```bash
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --force --seed
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan serve --host=0.0.0.0 --port=8000
```

Writable paths, whatever the host: `storage/` and `bootstrap/cache/`. A 500 on
every page with a clean log usually means one of them is root-owned.

## Production boot checklist

```bash
APP_ENV=production APP_DEBUG=false php artisan config:cache
```

- `/` , `/products/{id}` , `/cart` , `/login` , `/admin` , `/up` all 200.
- Sign in as the admin, open `/admin` — the dashboard renders with numbers.
- The stylesheet loads: a page with no CSS means the manifest or `APP_URL` is
  wrong (behind a proxy, set `TrustProxies` or `asset()` emits `http://` and the
  browser blocks it as mixed content).

## Rate limits

The storefront throttles per visitor, not per address: a signed-in user is
keyed by their id, a guest by their session, and the address carries a loose
600/minute ceiling only as a flood guard. That matters in Egypt, where one
carrier NAT address can be thousands of people.

The public API (`/api/v1/*`) has no cookie to key on, so it falls back to the
address: **60 requests/minute per IP**, 600/minute once the caller is
recognised by token or session. A reseller, a bot or a mobile app that calls
the API from a single server will hit 60/minute quickly — issue it an API key
(`/api/v1/reseller`) or raise the limit for that key, rather than opening the
address up.

## Tests

```bash
php artisan test
```

649 tests, 4035 assertions. The suite needs no network. It runs against MySQL 8.4
in CI; `DB_CONNECTION=sqlite DB_DATABASE=:memory:` also works for a quick look.
