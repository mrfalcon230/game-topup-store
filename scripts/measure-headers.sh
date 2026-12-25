#!/usr/bin/env bash
# Measure the security headers of every public page on a RUNNING copy of the app.
# Usage: measure-headers.sh [base-url] [outdir]
# Starts nothing itself: point it at a server you already have running, e.g.
#   php artisan serve --port=8099 &   then   ./measure-headers.sh http://127.0.0.1:8099
set -uo pipefail

BASE="${1:-http://127.0.0.1:8099}"
OUT="${2:-/tmp/headers}"
mkdir -p "$OUT"

# Every page a visitor or an attacker can reach without an account.
PATHS=(
  "/" "/cart" "/about" "/contact" "/faq" "/terms" "/privacy" "/refund-policy"
  "/track" "/login" "/register" "/sitemap.xml" "/robots.txt" "/up"
  "/this-page-does-not-exist-404"
  "/api/v1/products"
)

# The first product page, when the catalogue has one.
SLUG="$(curl -s --max-time 10 "$BASE/api/v1/products" \
  | sed -n 's/.*"slug":"\([^"]*\)".*/\1/p' | head -1)"
[ -n "$SLUG" ] && PATHS+=("/products/$SLUG")

REQUIRED=(
  "x-content-type-options: nosniff"
  "x-frame-options: DENY"
  "referrer-policy: strict-origin-when-cross-origin"
  "permissions-policy:"
  "cross-origin-opener-policy: same-origin"
  "cross-origin-resource-policy: same-origin"
  "content-security-policy:"
)

pass=0; fail=0
printf '%-46s %-6s %s\n' "PAGE" "STATUS" "MISSING / PROBLEM"
for p in "${PATHS[@]}"; do
  f="$OUT/$(echo "$p" | tr '/?' '__').hdr"
  code="$(curl -s -o /dev/null -D "$f" -w '%{http_code}' --max-time 15 "$BASE$p")"
  missing=""
  for h in "${REQUIRED[@]}"; do
    grep -qi "^${h%%:*}: *${h#*:}" "$f" 2>/dev/null || grep -qi "^${h%%:*}:.*${h#*:}" "$f" 2>/dev/null || missing="$missing [${h%%:*}]"
  done
  # CSP specifics that matter for XSS and clickjacking.
  csp="$(grep -i '^content-security-policy:' "$f" | tr -d '\r')"
  case "$csp" in
    *"object-src 'none'"*) ;;
    *) missing="$missing [object-src]" ;;
  esac
  case "$csp" in
    *"frame-ancestors 'none'"*) ;;
    *) missing="$missing [frame-ancestors]" ;;
  esac
  case "$csp" in
    *"base-uri 'self'"*) ;;
    *) missing="$missing [base-uri]" ;;
  esac
  if [ -n "$missing" ]; then
    fail=$((fail+1)); printf '%-46s %-6s %s\n' "$p" "$code" "MISSING:$missing"
  else
    pass=$((pass+1)); printf '%-46s %-6s %s\n' "$p" "$code" "ok"
  fi
done

echo
echo "pages ok: $pass   pages with gaps: $fail   (raw headers in $OUT)"
[ "$fail" -eq 0 ]
