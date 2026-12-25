# Deployment

## What happens on every deploy

1. **Image build** (`Dockerfile`, `runtime` stage): PHP-FPM + nginx, `composer install --no-dev --optimize-autoloader`, and the Vite assets built in a separate stage.
2. **Boot** (`docker/entrypoint.sh`):
   - `cache:clear` — **before anything else**. The store caches whole pages (`CacheStorefrontPage`), so a deploy without clearing the cache means visitors get the previous build's HTML: old favicon, old title, old price. That happened for real while the review tooling was running.
   - `config:cache` + `route:cache` + `view:cache` + `event:cache`.
   - `storage:link`.
   - `migrate --force` (once, from the app container, before traffic arrives).
3. **Containers**: `app` (nginx + php-fpm), `queue` (2 replicas), `scheduler` (1 replica, `schedule:run` every minute), `db` (MySQL 8.4, with a healthcheck and `depends_on: service_healthy`), `redis`.

## Before any build

```bash
composer install --no-dev --optimize-autoloader   # required before any run or build
```

The generated assets and where they come from:

| Asset | Where it is produced |
|---|---|
| `public/build` (CSS/JS) | the `assets` stage in `Dockerfile` (`npm ci && npm run build`) — also committed, for anyone running without Docker |
| `public/vendor/swagger-ui/*` | committed in the repository (2 MB): the `/docs` page has to work without internet, so it is not loaded from a CDN |
| `public/api/openapi.yaml` | committed; `ApiDocsTest` checks that it exists and that the page loads nothing from another host |

## Run commands

```bash
cp .env.example .env      # and fill in the values
docker compose -f docker-compose.prod.yml up -d --build
docker compose -f docker-compose.prod.yml exec app php artisan migrate --force
```

## APP_KEY

Generated **once** during setup: `php artisan key:generate`, then placed in `.env` / the secrets of every replica.
The entrypoint **refuses to boot** in production when `APP_KEY` is empty or `.env` is missing — generating a key inside the container gives every replica a different one, and sessions plus encrypted data are lost on every restart.

## Backups

> **Actual state: there is no scheduled script and no tested backup.** The commands below are documented manual steps — a backup that was never restored and verified is not a backup.

- **Database**: a daily `mysqldump` (the store runs MySQL, not Postgres), kept **off the server** (S3 or another bucket). The ready-made command is the script in the repo:
  `./scripts/backup.sh /path/outside/the/server`
  And from inside the container: `docker compose -f docker-compose.prod.yml exec -T app ./scripts/backup.sh`
- **Test the restore, not just the copy**: `./scripts/restore-drill.sh <backup file>` restores into a temporary place and compares the tables, and exits non-zero when the backup is corrupt.
- **Files**: on S3 (`FILESYSTEM_DISK=s3`), so nothing needs copying out of the container.
- **Restore drill**: once a month into an empty database. An untested backup is not a backup.

## Logs

`LOG_CHANNEL=stderr` in production: any collector (Loki/CloudWatch/Datadog) reads stdout. nginx writes one JSON line per request with `status` and `duration`. If files are required: `LOG_CHANNEL=daily` and `LOG_DAILY_DAYS=14`.

## Monitoring

- `GET /healthz` → 200 and `{"ok":true,"checks":{"database":true,"cache":true}}`, or 503 when either one is down.
- `php artisan health:check` runs the same check for Docker's `HEALTHCHECK`.
- Admin alerts land in the `admin_alerts` table: a payment failed, a payment succeeded on a cancelled order, a fulfilment failed permanently.

## Resource limits

`docker/php.ini`: `memory_limit=256M`, `max_execution_time=30`, `post_max_size=4M`. Containers: 512M for `app` and for the worker. `QUEUE_TIMEOUT=60` and `REDIS_QUEUE_RETRY_AFTER=120` — the rule is that `retry_after` must be larger than `timeout`, otherwise a job that is still running is handed to a second worker.

## Log ceiling

Every service in `docker-compose.prod.yml` has `max-size: 10m` and `max-file: 5` — a 50 MB ceiling per service. Without that ceiling the json-file driver grows until the disk fills and the site goes down.

## Managed platforms (Render and others)

`TRUSTED_PROXIES=172.16.0.0/12` is the container network range in docker-compose. On Render the platform proxy is outside that range, so you must set the platform's own value (or its ingress CIDR), otherwise `X-Forwarded-Proto` is ignored, `$request->isSecure()` stays false, and no HSTS is sent.

## The trusted proxy on Render (and any managed platform)

`TRUSTED_PROXIES=127.0.0.1` is correct for `docker-compose.prod.yml` only: nginx and php-fpm share a container, and nginx writes `X-Forwarded-For` with `$proxy_add_x_forwarded_for`, so the visitor's IP arrives.

On Render the platform terminates TLS, so `REMOTE_ADDR` is a Render proxy IP, not 127.0.0.1. If you leave the value as it is:
- `ip()` returns the same address for every visitor.
- Rate limits apply to the whole store instead of per visitor: `auth` 5 attempts/minute, `register` 5/hour, `contact` 5/hour, `checkout` 40/minute, `webhooks` 120/minute.
- HSTS is never sent, because `$request->isSecure()` stays false.

**The fix:** set the platform's real proxy range in `TRUSTED_PROXIES` (CIDR). Once you do, both values correct themselves together: `ip()` returns the visitor's address, and the edge's `X-Forwarded-Proto` is trusted so the `map $http_x_forwarded_proto $fwd_proto` in `docker/nginx.conf` passes it through, `$request->isSecure()` becomes true, and HSTS is sent. If the platform does not publish a fixed range, that limitation belongs here explicitly — the only stopgap is `*` with `$proxy_add_x_forwarded_for`, which means the first value in the chain (the one the client writes) is the one taken, i.e. spoofable. **Not recommended.**
