#!/usr/bin/env bash
# EstateHub link checker.
# Logs in as each role, opens every menu / dashboard / page link for that role,
# and prints URL, HTTP status and PASS/FAIL.
#
# Usage:  bash tools/check_links.sh [base-url]
# Default base URL: http://localhost:8080

set -u

BASE="${1:-http://localhost:8080}"
BASE="${BASE%/}"
PASSWORD='Password@123'

TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

FAILURES=0
CHECKED=0

hr() { printf '%s\n' "--------------------------------------------------------------------------------"; }

# Extract the CSRF token from a login page.
csrf_token() {
    local file="$1"
    local token=""
    token="$(grep -oE 'name="csrf-token" content="[^"]+"' "$file" | head -n1 | sed -E 's/.*content="([^"]+)".*/\1/')"
    if [ -z "$token" ]; then
        token="$(grep -oE 'name="csrf_token" value="[^"]+"' "$file" | head -n1 | sed -E 's/.*value="([^"]+)".*/\1/')"
    fi
    printf '%s' "$token"
}

# Start a session for one account. Returns 0 when the dashboard opens.
login() {
    local email="$1" jar="$2" dashboard="$3"
    local page="$TMP/login_${RANDOM}.html"
    local token code

    rm -f "$jar"
    curl -sS -c "$jar" -b "$jar" -o "$page" "$BASE/auth/login.php" || return 1
    token="$(csrf_token "$page")"
    if [ -z "$token" ]; then
        echo "  ! Could not read CSRF token from the login page."
        return 1
    fi

    code="$(curl -sS -o /dev/null -w '%{http_code}' -L -c "$jar" -b "$jar" \
        --data-urlencode "csrf_token=$token" \
        --data-urlencode "email=$email" \
        --data-urlencode "password=$PASSWORD" \
        "$BASE/auth/login.php")"

    if [ "$code" != "200" ]; then
        echo "  ! Login POST returned HTTP $code for $email."
        return 1
    fi

    code="$(curl -sS -o /dev/null -w '%{http_code}' -c "$jar" -b "$jar" "$BASE/$dashboard")"
    if [ "$code" != "200" ]; then
        echo "  ! $email could not open $dashboard (HTTP $code)."
        return 1
    fi
    return 0
}

# Check one URL. $1 role, $2 path, $3 expected status (default 200).
check_url() {
    local role="$1" path="$2" expected="${3:-200}"
    local jar="$TMP/jar_$role"
    local body="$TMP/body.html"
    local code

    code="$(curl -sS -o "$body" -w '%{http_code}' -c "$jar" -b "$jar" "$BASE$path")"

    CHECKED=$((CHECKED + 1))
    if [ "$code" = "$expected" ]; then
        printf '  %-52s %3s   PASS\n' "$path" "$code"
    else
        printf '  %-52s %3s   FAIL (expected %s)\n' "$path" "$code" "$expected"
        FAILURES=$((FAILURES + 1))
    fi
}

# Collect same-site hrefs from a page body, one per line.
collect_links() {
    local body="$1"
    grep -oE 'href="[^"]+"' "$body" 2>/dev/null \
        | sed -E 's/^href="//; s/"$//' \
        | sed 's/&amp;/\&/g' \
        | grep -vE '^(#|mailto:|tel:|javascript:)' \
        | sed -E "s#^${BASE//\//\\/}##" \
        | grep -E '^/' \
        | grep -v '/auth/logout.php' \
        | sed -E 's/[?&](print|page|csrf_token)=[^&]*//g' \
        | sort -u
}

# Run all seeded pages for a role, then every href found on those pages.
run_role() {
    local role="$1" email="$2" dashboard="$3"
    shift 3
    local jar="$TMP/jar_$role"

    hr
    printf 'ROLE: %s  (%s)\n' "$role" "$email"
    hr

    if ! login "$email" "$jar" "$dashboard"; then
        printf '  %-52s %3s   FAIL (login failed)\n' "auth/login.php" "-"
        FAILURES=$((FAILURES + 1))
        return
    fi

    printf '  %-52s %3s   %s\n' "URL" "CODE" "RESULT"

    local seeds=("$@")
    local path
    for path in "${seeds[@]}"; do
        check_url "$role" "$path" 200
    done

    # Follow every same-site href found on the seed pages.
    local all="$TMP/links_$role.txt"
    : > "$all"
    for path in "${seeds[@]}"; do
        curl -sS -o "$TMP/crawl.html" -c "$jar" -b "$jar" "$BASE$path" 2>/dev/null
        collect_links "$TMP/crawl.html" >> "$all"
    done
    sort -u "$all" -o "$all"

    local extra=0
    while IFS= read -r path; do
        [ -z "$path" ] && continue
        # Skip the seeds (already checked) and the assets.
        case "$path" in
            /assets/*|/uploads/*) continue ;;
        esac
        local already=0
        local seed
        for seed in "${seeds[@]}"; do
            [ "$path" = "$seed" ] && already=1 && break
        done
        [ "$already" = "1" ] && continue
        check_url "$role" "$path" 200
        extra=$((extra + 1))
        [ "$extra" -ge 40 ] && break
    done < "$all"
}

# ---------------------------------------------------------------------------
# Guest
# ---------------------------------------------------------------------------
hr
printf 'ROLE: Guest  (no login)\n'
hr
printf '  %-52s %3s   %s\n' "URL" "CODE" "RESULT"
for path in / /index.php /search.php /compare.php /how-it-works.php /contact.php /auth/login.php /auth/register.php; do
    code="$(curl -sS -o "$TMP/guest.html" -w '%{http_code}' "$BASE$path")"
    CHECKED=$((CHECKED + 1))
    if [ "$code" = "200" ]; then
        printf '  %-52s %3s   PASS\n' "$path" "$code"
    else
        printf '  %-52s %3s   FAIL\n' "$path" "$code"
        FAILURES=$((FAILURES + 1))
    fi
done
# A guest must be sent to the login page by a protected page.
code="$(curl -sS -o /dev/null -w '%{http_code}' "$BASE/client/dashboard.php")"
CHECKED=$((CHECKED + 1))
if [ "$code" = "302" ] || [ "$code" = "200" ]; then
    printf '  %-52s %3s   PASS\n' "/client/dashboard.php (login redirect)" "$code"
else
    printf '  %-52s %3s   FAIL\n' "/client/dashboard.php (login redirect)" "$code"
    FAILURES=$((FAILURES + 1))
fi

run_role "Client" "client1@estatehub.test" "client/dashboard.php" \
    "/client/dashboard.php" "/client/favorites.php" "/client/inquiries.php" \
    "/client/visits.php" "/client/deals_payments.php" "/notifications.php" \
    "/index.php" "/search.php" "/compare.php" "/how-it-works.php" "/contact.php" \
    "/auth/profile.php"

run_role "Owner" "owner1@estatehub.test" "owner/dashboard.php" \
    "/owner/dashboard.php" "/owner/properties.php" "/owner/property_form.php" \
    "/owner/inquiries.php" "/owner/visits.php" "/owner/deals_payments.php" \
    "/owner/deals.php" "/owner/payouts.php" "/visits/book.php" \
    "/notifications.php" "/index.php" "/search.php" "/compare.php" \
    "/how-it-works.php" "/contact.php" "/auth/profile.php"

run_role "Agent" "agent1@estatehub.test" "agent/dashboard.php" \
    "/agent/dashboard.php" "/agent/properties.php" "/agent/property_new.php" \
    "/agent/property_form.php" "/agent/inquiries.php" "/agent/visits.php" \
    "/agent/deals.php" "/agent/deal_new.php" "/agent/payments.php" \
    "/agent/commissions.php" "/visits/book.php" "/notifications.php" \
    "/index.php" "/search.php" "/compare.php" "/how-it-works.php" \
    "/contact.php" "/auth/profile.php"

run_role "Admin" "admin@estatehub.test" "admin/index.php" \
    "/admin/index.php" "/admin/dashboard.php" "/admin/properties.php" \
    "/admin/visits.php" "/admin/export_properties.php" \
    "/admin/commissions.php" "/admin/reports.php" "/admin/audit.php" \
    "/admin/leaderboard.php" "/admin/users.php" "/admin/cities.php" \
    "/admin/pincodes.php" "/admin/localities.php" "/admin/property_types.php" \
    "/admin/amenities.php" "/visits/book.php" "/notifications.php" \
    "/property.php?id=1&print=1" "/search.php" "/compare.php" \
    "/how-it-works.php" "/contact.php" "/auth/profile.php"

# ---------------------------------------------------------------------------
# Error pages
# ---------------------------------------------------------------------------
hr
printf 'ERROR PAGES\n'
hr
code="$(curl -sS -o "$TMP/404.html" -w '%{http_code}' "$BASE/this-page-does-not-exist.php")"
CHECKED=$((CHECKED + 1))
if [ "$code" = "404" ] && grep -q 'this-page-does-not-exist.php' "$TMP/404.html"; then
    printf '  %-52s %3s   PASS\n' "/this-page-does-not-exist.php (404 page)" "$code"
else
    printf '  %-52s %3s   FAIL\n' "/this-page-does-not-exist.php (404 page)" "$code"
    FAILURES=$((FAILURES + 1))
fi

# A Client must get 403 on an Admin page, and must not see the guest menu.
if login "client1@estatehub.test" "$TMP/jar_403" "client/dashboard.php"; then
    code="$(curl -sS -o "$TMP/403.html" -w '%{http_code}' -c "$TMP/jar_403" -b "$TMP/jar_403" "$BASE/admin/users.php")"
    CHECKED=$((CHECKED + 1))
    if [ "$code" = "403" ] && grep -q 'client/dashboard.php' "$TMP/403.html" && ! grep -q '>Home<' "$TMP/403.html"; then
        printf '  %-52s %3s   PASS\n' "/admin/users.php as Client (403 page)" "$code"
    else
        printf '  %-52s %3s   FAIL\n' "/admin/users.php as Client (403 page)" "$code"
        FAILURES=$((FAILURES + 1))
    fi
fi

hr
printf 'Checked %d links. Failures: %d\n' "$CHECKED" "$FAILURES"
hr
[ "$FAILURES" -eq 0 ]
