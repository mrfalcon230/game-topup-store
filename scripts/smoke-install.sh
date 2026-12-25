#!/usr/bin/env bash
# smoke-install.sh — prove that a clean install can take an order.
#
# Every regression that mattered shipped green: 472 unit tests passed while a
# fresh `cp .env.example .env && migrate --seed` came up with no usable payment
# gateway, so the checkout page had no gateway radio and no order could be
# placed. Unit tests set their config directly; this script does what a person
# does — copies the example env, seeds, serves, and buys something.
#
#   ./scripts/smoke-install.sh
#
# Exit 0 = a real order was created. Exit 1 = the shop cannot sell.

set -uo pipefail
cd "$(dirname "$0")/.."
REPO="$(pwd)"

PHP_BIN="${PHP_BIN:-php}"
PORT="${SMOKE_PORT:-8137}"
WORK="$(mktemp -d /tmp/smoke-install.XXXXXX)"
SERVER_PID=""

cleanup() {
    [ -n "$SERVER_PID" ] && kill "$SERVER_PID" 2>/dev/null
    rm -rf "$WORK"
}
trap cleanup EXIT

fail() { echo "FAILED: $*" >&2; exit 1; }

# ---- 1. a clean checkout of the tree, with the example env ----
tar --exclude=./vendor --exclude=./node_modules --exclude=./.git \
    --exclude=./.env --exclude=./storage/logs --exclude=./database/database.sqlite \
    -czf "$WORK/tree.tar.gz" . || fail "could not archive the tree"
mkdir -p "$WORK/app" && tar -xzf "$WORK/tree.tar.gz" -C "$WORK/app" || fail "could not unpack"
cd "$WORK/app" || fail "could not enter the copy"

[ -d vendor ] || ln -s "$REPO/vendor" vendor || fail "no vendor directory to reuse"

cp .env.example .env || fail "no .env.example"

# The example points at MySQL. Run this against it — that is the database the
# shop is built for — and fall back to sqlite only where no server is running,
# so the script still proves the install on a machine without one.
if [ -n "${SMOKE_DB_CONNECTION:-}" ]; then
    sed -i "s|^DB_CONNECTION=.*|DB_CONNECTION=$SMOKE_DB_CONNECTION|" .env
fi

if grep -q '^DB_CONNECTION=mysql' .env; then
    if ! "$PHP_BIN" -r 'exit(@fsockopen(getenv("SMOKE_DB_HOST") ?: "127.0.0.1", (int) (getenv("SMOKE_DB_PORT") ?: 3306)) ? 0 : 1);'; then
        echo "note: no MySQL on 127.0.0.1:3306 — running this install on sqlite instead" >&2
        sed -i "s|^DB_CONNECTION=.*|DB_CONNECTION=sqlite|" .env
        sed -i "s|^DB_DATABASE=.*|DB_DATABASE=$WORK/app/database/database.sqlite|" .env
    fi
fi

if grep -q '^DB_CONNECTION=sqlite' .env; then
    grep -q "^DB_DATABASE=$WORK" .env || sed -i "s|^DB_DATABASE=.*|DB_DATABASE=$WORK/app/database/database.sqlite|" .env
    mkdir -p database && : > database/database.sqlite
fi

"$PHP_BIN" artisan key:generate --force >/dev/null 2>&1 || fail "key:generate"
"$PHP_BIN" artisan migrate --seed --force >/dev/null 2>&1 || fail "migrate --seed"

# ---- 2. serve it ----
"$PHP_BIN" artisan serve --host=127.0.0.1 --port="$PORT" > "$WORK/serve.log" 2>&1 &
SERVER_PID=$!

for _ in $(seq 1 40); do
    curl -sf -o /dev/null "http://127.0.0.1:$PORT/" && break
    sleep 0.5
done
curl -sf -o /dev/null "http://127.0.0.1:$PORT/" || { tail -5 "$WORK/serve.log" >&2; fail "the server never answered"; }

# ---- 3. sign in as the seeded demo customer ----
JAR="$WORK/cookies.txt"
LOGIN_HTML="$(curl -s -c "$JAR" "http://127.0.0.1:$PORT/login")" || fail "GET /login"
TOKEN="$(printf '%s' "$LOGIN_HTML" | grep -o 'name="_token" value="[^"]*' | head -1 | sed 's/.*value="//')"
[ -n "$TOKEN" ] || fail "no CSRF token on /login"

curl -s -b "$JAR" -c "$JAR" -X POST "http://127.0.0.1:$PORT/login" \
    -d "_token=$TOKEN" -d "email=customer@example.com" -d "password=topup-demo-2026" \
    -o /dev/null || fail "POST /login"

# ---- 4. the checkout page must offer a gateway ----
CHECKOUT="$(curl -s -b "$JAR" "http://127.0.0.1:$PORT/checkout")" || fail "GET /checkout"
printf '%s' "$CHECKOUT" | grep -q 'name="gateway"' \
    || fail "the checkout page has no gateway input — a fresh install cannot take money"
printf '%s' "$CHECKOUT" | grep -q 'مفيش بوابة دفع متاحة' \
    && fail "the checkout page says no gateway is available"

TOKEN="$(printf '%s' "$CHECKOUT" | grep -o 'name="_token" value="[^"]*' | head -1 | sed 's/.*value="//')"
PRODUCT_ID="$("$PHP_BIN" -r '
    require "vendor/autoload.php";
    $app = require "bootstrap/app.php";
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    echo App\Models\Product::query()->where("is_active", true)->value("id");
')"
[ -n "$PRODUCT_ID" ] || fail "no active product to buy"

# ---- 5. buy it ----
curl -s -b "$JAR" -c "$JAR" -X POST "http://127.0.0.1:$PORT/checkout" \
    --data-urlencode "_token=$TOKEN" \
    --data-urlencode "name=عميل تجريبي" \
    --data-urlencode "email=customer@example.com" \
    --data-urlencode "gateway=fakegateway" \
    --data-urlencode "checkout_key=smoke-$(date +%s)-$$" \
    --data-urlencode "items=[{\"product_id\":$PRODUCT_ID,\"quantity\":1}]" \
    -o /dev/null -w '%{http_code}' > "$WORK/status.txt"

ORDER_COUNT="$("$PHP_BIN" -r '
    require "vendor/autoload.php";
    $app = require "bootstrap/app.php";
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    echo App\Models\Order::query()->count();
')"

echo "POST /checkout -> $(cat "$WORK/status.txt"), orders in the database: $ORDER_COUNT"

[ "${ORDER_COUNT:-0}" -ge 1 ] || fail "the checkout answered but no order was created"

# ---- 6. an upload has to land on this machine, not in a bucket ----
# .env.example shipped FILESYSTEM_DISK=s3 inside the production block. It was
# live, so a local install uploaded product images to a bucket with no keys and
# the image silently never appeared. An order still went through, which is why
# this step exists separately from the order step.
UPLOAD="$("$PHP_BIN" -r '
    require "vendor/autoload.php";
    $app = require "bootstrap/app.php";
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $disk = (string) config("filesystems.default");
    try {
        Illuminate\Support\Facades\Storage::disk($disk)->put("smoke/upload.txt", "ok");
        $stored = Illuminate\Support\Facades\Storage::disk($disk)->exists("smoke/upload.txt");
        echo $disk."|".($stored ? "stored" : "missing")."|".Illuminate\Support\Facades\Storage::disk($disk)->path("smoke/upload.txt");
    } catch (\Throwable $e) {
        echo $disk."|error|".$e->getMessage();
    }
')"
UPLOAD_DISK="${UPLOAD%%|*}"
UPLOAD_REST="${UPLOAD#*|}"
UPLOAD_STATE="${UPLOAD_REST%%|*}"
UPLOAD_PATH="${UPLOAD_REST#*|}"

echo "upload disk -> $UPLOAD_DISK, state: $UPLOAD_STATE"

case "$UPLOAD_DISK" in
    s3|gcs|ftp|sftp) fail "the default disk on a local install is $UPLOAD_DISK: uploads leave the machine" ;;
esac

[ "$UPLOAD_STATE" = "stored" ] || fail "the upload did not land on the default disk ($UPLOAD_STATE)"
[ -f "$UPLOAD_PATH" ] || fail "the disk said stored but no file is at $UPLOAD_PATH"

echo "OK: a clean install takes an order and keeps its uploads on this machine."
