# Running this in production

The bundled `docker-compose.yml` is a demo: it runs the PHP built-in server so a
buyer can see the store in two minutes. It is not what you put in front of
customers. This is.

## The shape

```
Internet → CDN / TLS → nginx → php-fpm (N workers) → MySQL + Redis
                                    ↘ queue workers (2+) → scheduler (1)
```

Four moving parts, all stateless except the database and Redis, so you scale by
adding app containers behind the load balancer.

## 1. PHP-FPM and opcache

`opcache` is the single biggest win: without it every request re-parses every
PHP file. In `php.ini`:

```ini
opcache.enable=1
opcache.memory_consumption=256
opcache.interned_strings_buffer=32
opcache.max_accelerated_files=20000
opcache.validate_timestamps=0      ; restart php-fpm after each deploy
opcache.jit=tracing
opcache.jit_buffer_size=128M

realpath_cache_size=4096K
realpath_cache_ttl=600
```

`validate_timestamps=0` means a deploy must reload php-fpm (`docker compose
exec app kill -USR2 1` or `systemctl reload php8.3-fpm`). Forgetting it is the
one way to serve old code after a release.

Pool sizing: `pm=dynamic`, `pm.max_children` ≈ (available RAM − DB cache) /
40 MB. A 4 GB box with MySQL on the same machine comfortably runs 40–50
children.

## 2. nginx

```nginx
server {
    listen 80;
    server_name shop.example.com;
    root /var/www/html/public;

    index index.php;
    charset utf-8;
    client_max_body_size 8m;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass app:9000;
        fastcgi_index index.php;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT $realpath_root;
        fastcgi_read_timeout 30s;
    }

    location ~* \.(css|js|woff2|png|jpg|svg)$ {
        expires 30d;
        access_log off;
        add_header Cache-Control "public, immutable";
    }

    gzip on;
    gzip_types text/css application/javascript application/json image/svg+xml;
}
```

Payment webhooks are POSTs to `/api/v1/webhooks/{gateway}` — they must not be
cached or rate-limited by the CDN. Keep those paths out of any CDN rule.

## 3. Environment

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://shop.example.com

DB_CONNECTION=mysql
DB_HOST=db
DB_DATABASE=topup
DB_USERNAME=topup
DB_PASSWORD=…

CACHE_STORE=redis          # the catalog page cache lives here
SESSION_DRIVER=redis
QUEUE_CONNECTION=redis

REDIS_HOST=redis
```

Then, on every deploy:

```bash
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache
```

Cached config means `env()` only works inside `config/` files — it already does
in this codebase.

## 4. Workers

Two kinds of process, both under a supervisor (supervisord, systemd, or the
`queue` service in compose):

```bash
php artisan queue:work --queue=default --tries=3 --max-time=3600 --sleep=1
php artisan schedule:work            # or cron: * * * * * php artisan schedule:run
```

`queue:work` restarts itself every hour to shed leaked memory. Run at least two
so one deploy or crash does not stop delivery. The scheduler runs the order
expiry sweep, the exchange-rate refresh and the queue keep-alive.

## 5. Database

SQLite is fine for a demo and for a shop doing a few orders a day. For anything
concurrent, MySQL 8 or PostgreSQL 16 with:

- `innodb_buffer_pool_size` at ~60% of RAM
- connections ≥ php-fpm `max_children` + queue workers + 5
- the indexes already in the migrations (`products_active_platform_price_idx`,
  `orders_status_created_idx`, `product_codes_product_status_id_idx`, …)

Read replicas are not needed until the write load is the bottleneck; the
storefront is read-heavy and the catalog cache absorbs most of it.

## 6. What to watch

| Signal | Where | Why |
| --- | --- | --- |
| p95 response time | nginx `$request_time` | first sign of saturation |
| php-fpm `max children reached` | fpm status page | pool too small, or a slow query |
| queue depth | `jobs` table / Redis list | delivery falling behind |
| failed jobs | `failed_jobs` | webhook endpoints or suppliers failing |
| 5xx rate | logs / Sentry | |

## 7. Scaling order

1. Turn on opcache and config cache. (10× before you buy anything.)
2. Move cache and sessions to Redis. (Stops the DB doing session writes.)
3. Add a second app container behind the balancer.
4. Add queue workers — fulfillment and webhooks scale independently of HTTP.
5. Move the database to its own machine.
6. Only then think about read replicas or sharding.

The catalog page cache keys include a catalog version that is bumped on every
product, code, category or rate change, so a second container invalidating
through Redis invalidates for all of them.
