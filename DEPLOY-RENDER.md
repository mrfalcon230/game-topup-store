# Deploying the store on Render

The repository ships `Dockerfile`, `docker/entrypoint.sh` and `render.yaml`.

## What the image does

- `php:8.3-cli-alpine` with the `pdo_sqlite` extension; Composer dependencies are installed in their own stage with `--no-dev`.
- CSS and JS are built in a second stage with `npm ci && npm run build`.
- The store runs on **SQLite** at `database/database.sqlite` — there is no separate database service.
  **That is for a Render demo only.** The project default is **MySQL 8+**
  (`docker compose up -d` starts the database, the app, the worker and the scheduler
  together). For a production Render deploy, attach an external MySQL (PlanetScale, RDS or
  any other provider) and set `DB_HOST`/`DB_DATABASE`/`DB_USERNAME`/`DB_PASSWORD`; the image
  already carries `pdo_mysql`.

## How the entrypoint copes with a wiped disk

`docker/entrypoint.sh` runs, in order:

1. If `.env` is missing, copy it from `.env.example`.
2. If `APP_KEY` is empty, generate one.
3. If `APP_URL` is empty and `RENDER_EXTERNAL_URL` is set (Render provides it), use it — so links and CSS do not point at 127.0.0.1.
4. `php artisan migrate --force`.
5. `php artisan store:seeded` — run `db:seed --force` when the store is empty. The check is on the data, not on the file, so a second boot does not duplicate products.
6. `storage:link`, then cache config, routes and views.
7. Start `php artisan serve` on `$PORT`.

## Render steps (manual, from your account)

1. Connect GitHub and pick the repository; Render reads `render.yaml` by itself.
2. Service `topup-store`, Free plan, Frankfurt region.
3. In Environment:
   - `ADMIN_EMAIL` — the address you will sign in to the admin panel with.
   - `ADMIN_PASSWORD` — Render generates it (`generateValue: true`); read it from the dashboard, it is not written in any file here.
   - `APP_KEY` — Render generates it the same way.
4. Health check on `/up`.
5. The first deploy takes a few minutes (the asset build). After that the stable URL is `https://<service>.onrender.com`.

## Things to know

- **The free plan sleeps the service when idle** (~50 seconds on the first request after a pause).
- **Every deploy gets a fresh disk**, so the entrypoint re-seeds. Real data (orders, codes) is lost — this is a demo store, not a running shop.
- Email is not configured, so no mail is sent; orders appear in the admin panel only.
