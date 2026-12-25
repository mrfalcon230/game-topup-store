#!/usr/bin/env bash
# measure-nginx.sh — check the headers nginx serves for files that never reach
# PHP, and that a misconfiguration cannot hand out an env file or a database.
#
#   ./scripts/measure-nginx.sh http://127.0.0.1:8080
#
# Exit 0 = every rule holds. Exit 1 = a rule failed (the report says which).

set -uo pipefail
BASE="${1:-http://127.0.0.1:8080}"
FAILED=0

check() {
    local path="$1" want="$2" name="$3"
    local headers status
    headers="$(curl -sI "$BASE$path")"
    status="$(printf '%s' "$headers" | head -1 | awk '{print $2}')"

    if [ "$want" = "deny" ]; then
        if [ "$status" = "403" ] || [ "$status" = "404" ]; then
            printf 'ok    %-34s %s (blocked)\n' "$path" "$status"
        else
            printf 'FAIL  %-34s %s (served, should be blocked)\n' "$path" "$status"
            FAILED=1
        fi
        return
    fi

    if printf '%s' "$headers" | grep -qi "^$name:"; then
        printf 'ok    %-34s %s\n' "$path" "$name"
    else
        printf 'FAIL  %-34s missing %s\n' "$path" "$name"
        FAILED=1
    fi
}

ASSET="$(curl -s "$BASE/" | grep -o '/build/assets/app-[^"]*\.js' | head -1)"
[ -n "$ASSET" ] || ASSET="/build/assets/missing.js"

echo "measuring $BASE"
check "/"                        "" "x-content-type-options"
check "$ASSET"                   "" "x-content-type-options"
check "$ASSET"                   "" "cross-origin-resource-policy"
check "$ASSET"                   "" "cache-control"
check "/vendor/swagger-ui/swagger-ui.css" "" "x-content-type-options"
check "/api/docs/index.html"     "" "content-security-policy"
check "/api/docs/index.html"     "" "x-content-type-options"
check "/api/openapi.yaml"        "" "cross-origin-resource-policy"
check "/.env"                    deny ""
check "/database.sqlite"         deny ""
check "/storage/logs/laravel.log" deny ""

[ "$FAILED" -eq 0 ] && echo "all header rules hold" || echo "some rules failed"
exit "$FAILED"
