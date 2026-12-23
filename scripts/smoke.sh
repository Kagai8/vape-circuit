#!/usr/bin/env bash
set -euo pipefail

BASE_URL="${BASE_URL:-http://localhost:8102}"
BASE_URL="${BASE_URL%/}"
FORWARDED_PROTO="${SMOKE_FORWARDED_PROTO:-}"
TMP_DIR="$(mktemp -d)"
trap 'rm -rf "$TMP_DIR"' EXIT

fail() {
    echo "SMOKE FAIL: $*" >&2
    exit 1
}

pass() {
    echo "SMOKE OK: $*"
}

request() {
    local name="$1"
    local path="$2"
    local expected="$3"
    local body="$TMP_DIR/${name}.body"
    local headers="$TMP_DIR/${name}.headers"
    local curl_args=(-sS --max-time 20 -o "$body" -D "$headers" -w "%{http_code}")

    if [ -n "$FORWARDED_PROTO" ]; then
        curl_args+=(-H "X-Forwarded-Proto: ${FORWARDED_PROTO}")
    fi

    local status
    status="$(curl "${curl_args[@]}" "${BASE_URL}${path}")" || fail "request to ${path} failed"

    if [ "$status" != "$expected" ]; then
        fail "${name}: expected HTTP ${expected} for ${path}, got ${status}"
    fi

    printf '%s' "$body"
}

assert_no_debug_output() {
    local name="$1"
    local body="$2"

    if grep -Eqi 'Whoops, looks like something went wrong|Stack trace|vendor/laravel/framework|APP_KEY=|SQLSTATE\[|Ignition' "$body"; then
        fail "${name} exposes debug output"
    fi
}

UP_BODY="$(request up /up 200)"
pass "/up returns 200"
assert_no_debug_output up "$UP_BODY"

HOME_BODY="$(request home / 200)"
pass "homepage returns 200"
assert_no_debug_output home "$HOME_BODY"

if ! grep -qi 'Vape Circuit' "$HOME_BODY"; then
    fail "homepage does not contain the store name"
fi

NOT_FOUND_BODY="$(request not-found /__smoke_missing_page__ 404)"
pass "missing page returns 404"
assert_no_debug_output not-found "$NOT_FOUND_BODY"

ROBOTS_BODY="$(request robots /robots.txt 200)"
grep -q 'Disallow: /admin' "$ROBOTS_BODY" || fail "robots.txt is missing the admin exclusion"
grep -q 'Sitemap:' "$ROBOTS_BODY" || fail "robots.txt is missing the sitemap line"
pass "robots.txt is plain text with exclusions and sitemap"

SITEMAP_BODY="$(request sitemap /sitemap.xml 200)"
grep -q '<urlset' "$SITEMAP_BODY" || fail "sitemap.xml is not a sitemap"
pass "sitemap.xml returns XML"

HOME_HEADERS="$TMP_DIR/home.headers"
grep -qi '^x-content-type-options: *nosniff' "$HOME_HEADERS" || fail "missing X-Content-Type-Options header"
grep -qi '^x-frame-options: *SAMEORIGIN' "$HOME_HEADERS" || fail "missing X-Frame-Options header"
grep -qi '^referrer-policy: *strict-origin-when-cross-origin' "$HOME_HEADERS" || fail "missing Referrer-Policy header"
grep -qi '^permissions-policy:.*camera=()' "$HOME_HEADERS" || fail "missing Permissions-Policy header"
pass "security headers present"

if [ "$FORWARDED_PROTO" = "https" ] || [[ "$BASE_URL" == https://* ]]; then
    grep -qi '^strict-transport-security:.*max-age=' "$HOME_HEADERS" || fail "missing HSTS header on secure response"
    pass "HSTS header present on secure response"
fi

ASSET_PATH="$(grep -oE '/build/assets/[^"'"'"' ]+\.(css|js)' "$HOME_BODY" | head -n 1 || true)"

if [ -n "$ASSET_PATH" ]; then
    request asset "$ASSET_PATH" 200 >/dev/null
    pass "built asset loads (${ASSET_PATH})"
else
    fail "no built CSS/JS asset found in homepage markup"
fi

echo "Smoke checks passed for ${BASE_URL}."
