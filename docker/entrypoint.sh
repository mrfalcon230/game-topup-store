#!/bin/sh
#
# Boot sequence for a container whose disk does not survive a deploy.
#
# On a free host the filesystem is thrown away between releases, so the
# database has to rebuild itself every time the container starts: migrate, then
# seed only when the store is empty. Seeding twice would double every product,
# so the check is the data, not the presence of the file.
set -e

if [ ! -f .env ]; then
    cp .env.example .env
fi

# A key has to exist before anything encrypts or signs. Prefer the platform's
# value so sessions and encrypted columns survive a restart.
if [ -z "${APP_KEY:-}" ] && ! grep -q '^APP_KEY=base64' .env; then
    php artisan key:generate --force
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

php artisan migrate --force

# Empty store (fresh disk) or a database that lost its rows: build it again.
if ! php artisan store:seeded >/dev/null 2>&1; then
    echo "seeding an empty store"
    php artisan db:seed --force
fi

php artisan storage:link >/dev/null 2>&1 || true
php artisan package:discover --ansi >/dev/null 2>&1 || true
php artisan config:cache
php artisan route:cache
php artisan view:cache

exec "$@"
