#!/bin/sh
#
# Boot sequence for a container whose disk does not survive a deploy.
#
# On a free host the filesystem is thrown away between releases, so the
# database has to rebuild itself every time the container starts: migrate, then
# seed only when the store is empty. Seeding twice would double every product,
# so the check is the data, not the presence of the file.
set -e

# A missing .env is a setup mistake, not something to paper over: copying the
# example would boot the shop with the example database password and debug
# settings. Only a local run may fall back to the example.
# A host that injects its settings as environment variables (Render, Fly, a
# Kubernetes secret) has no .env inside the image, and does not need one: Laravel
# reads the environment first. Refusing to boot there made a correctly
# configured deploy fail on its first line. A production container with no .env
# and no APP_KEY is still a setup mistake.
if [ ! -f .env ]; then
    if [ "${APP_ENV:-production}" = "production" ] && [ -z "${APP_KEY:-}" ]; then
        echo "refusing to boot: no .env and no APP_KEY in the environment" >&2
        exit 1
    fi

    if [ "${APP_ENV:-production}" != "production" ]; then
        cp .env.example .env
    fi
fi

# A key has to exist before anything encrypts or signs, and every replica must
# share it: generating one here gave each container its own, so sessions and
# encrypted columns broke on every restart. Generate it once at setup
# (`php artisan key:generate`), pass it in, and refuse to boot without it.
if [ -z "${APP_KEY:-}" ] && ! grep -q '^APP_KEY=base64' .env; then
    if [ "${APP_ENV:-production}" = "production" ]; then
        echo "refusing to boot: APP_KEY is empty. Generate one with 'php artisan key:generate' and set it for every replica." >&2
        exit 1
    fi
    php artisan key:generate --force
fi

# docker-compose.yml ships a fixed APP_KEY so `docker compose up` gives a
# working shop with no setup step. That value is published, so it encrypts
# nothing: anyone can forge a session cookie with it. A container that is about
# to run in production with it is a deployment that would look healthy and be
# open, so it stops here, before migrations, rather than at the first request.
DEMO_APP_KEY='base64:Sj1/7h3HFDaw2hGbBhtdXUlWjC0y1fY3vmtdz+iTWyk='
effective_key="${APP_KEY:-$(grep -E '^APP_KEY=' .env 2>/dev/null | tail -1 | cut -d= -f2- | tr -d '\"')}"

if [ "$effective_key" = "$DEMO_APP_KEY" ]; then
    if [ "${APP_ENV:-production}" = "production" ]; then
        echo "refusing to boot: this is the published demo APP_KEY from docker-compose.yml. Generate your own with 'php artisan key:generate' and set it for every replica." >&2
        exit 1
    fi
    echo "warning: using the published demo APP_KEY. Fine for a look around; run 'php artisan key:generate' before you take money." >&2
fi

# Render knows its own public URL and exports it; without it every link on the
# page would point at 127.0.0.1 and the CSS would be blocked as mixed content.
if [ -z "${APP_URL:-}" ] && [ -n "${RENDER_EXTERNAL_URL:-}" ]; then
    export APP_URL="$RENDER_EXTERNAL_URL"
fi

mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views \
         storage/logs bootstrap/cache database

if [ ! -f database/database.sqlite ]; then
    : > database/database.sqlite
fi

# The nginx config trusts exactly one edge address for X-Forwarded-*, and that
# address comes from EDGE_PROXY_CIDR. Default: loopback, i.e. trust nobody but
# this container's own nginx.
if [ -f /etc/nginx/nginx.conf ]; then
    edge_cidr="${EDGE_PROXY_CIDR:-127.0.0.1}"
    sed -i "s|__EDGE_PROXY_CIDR__|${edge_cidr}|g" /etc/nginx/nginx.conf

    # A host that hands out its own port (Render sets PORT) has to be listened
    # on: the config shipped 8080 in the file, so the health check hit a closed
    # port and the deploy never went live.
    http_port="${PORT:-8080}"
    sed -i "s|__HTTP_PORT__|${http_port}|g" /etc/nginx/nginx.conf
fi

# The API reference is a static file, so nothing in Laravel can gate it. A shop
# that does not need it should not serve it: the file is removed at boot unless
# API_DOCS_ENABLED=true.
if [ "${API_DOCS_ENABLED:-false}" != "true" ] && [ -d /var/www/html/public/api/docs ]; then
    rm -rf /var/www/html/public/api/docs
fi

# Migrations and seeding belong to one container only. Every replica used to run
# them: four concurrent `migrate --force` race on the migrations table on a first
# deploy, and four seeders can each see an empty store and double the catalogue.
# The compose file starts the app with RUN_MIGRATIONS=true and the workers with
# false, and the seed itself takes a lock for the case where two apps overlap.
if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    php artisan migrate --force --isolated

    if ! php artisan store:seeded >/dev/null 2>&1; then
        echo "seeding an empty store"
        php artisan db:seed --force
    fi

    # Addons shipped in addons/ are registered switched off. Without this the
    # admin screen opens empty and the owner thinks nothing was installed.
    php artisan addons:discover || true
fi

php artisan storage:link >/dev/null 2>&1 || true

# Frozen config for a production image. Done once, not twice: every extra run
# costs boot time on every replica.
if [ "${APP_ENV:-production}" = "production" ]; then
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache
    php artisan event:cache
fi

exec "$@"
