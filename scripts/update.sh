#!/usr/bin/env bash
#
# Moves an installed shop to the version in this directory.
#
#   ./scripts/update.sh
#
# It copies the database before it migrates, because a migration that goes wrong
# is the one thing an update cannot take back.

set -euo pipefail

cd "$(dirname "$0")/.."

if [ ! -d vendor ]; then
    echo "vendor is missing: run 'composer install --no-dev --optimize-autoloader' first." >&2
    exit 1
fi

# A copy of the database before the migrations touch it.
if [ ! -x scripts/backup.sh ]; then
    echo "scripts/backup.sh is missing; refusing to migrate without a copy." >&2
    exit 1
fi

./scripts/backup.sh

php artisan down --retry=30 || true

php artisan migrate --force

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

php artisan storage:link >/dev/null 2>&1 || true

php artisan up

echo "updated to $(php artisan tinker --execute='echo config("app.version");' 2>/dev/null | tail -1)"
