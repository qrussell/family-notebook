#!/usr/bin/env bash
# Runs theme_check.js on the default theme, then on each theme zip given (or, with FIXTURES set
# to a clone of lab/wp-test-fixtures, on themes/divi4/Divi.zip and themes/divi5/Divi.zip).
# The default theme's run is the baseline the others' styles are compared with.
#   tests/site/theme-matrix.sh /path/Divi4.zip /path/Divi5.zip
#   FIXTURES=/tmp/fixtures tests/site/theme-matrix.sh
# Reports land in $REPORTS (default /tmp/famnb-theme-reports/<name>/). Exits 1 if any run fails.
set -uo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
REPORTS="${REPORTS:-/tmp/famnb-theme-reports}"
ZIPS=("$@")
if [ ${#ZIPS[@]} -eq 0 ] && [ -n "${FIXTURES:-}" ]; then
    for v in divi4 divi5; do
        if [ -f "$FIXTURES/themes/$v/Divi.zip" ]; then ZIPS+=("$FIXTURES/themes/$v/Divi.zip"); else echo "No themes/$v/Divi.zip in $FIXTURES: skipped."; fi
    done
fi
rm -rf "$REPORTS"; mkdir -p "$REPORTS"
failed=()
run() { # name [zip]
    local name="$1" zip="${2:-}"
    echo; echo "=== $name ==="
    if ! THEME_ZIP="$zip" "$HERE/setup-site.sh"; then failed+=("$name (site setup)"); return; fi
    cp /tmp/famnb-site/server.log "$REPORTS/$name-server.log" 2>/dev/null || true
    if ! OUT="$REPORTS/$name" BASELINE="$( [ "$name" = default ] || echo "$REPORTS/default" )" node "$HERE/theme_check.js"; then failed+=("$name"); fi
    cp /tmp/famnb-site/site/wp-content/debug.log "$REPORTS/$name/php-debug.log" 2>/dev/null || true
}
run default
for zip in "${ZIPS[@]}"; do
    n="$(unzip -Z1 "$zip" | sed -n '1s#/.*##p')"
    v="$(unzip -p "$zip" "$n/style.css" 2>/dev/null | sed -n 's/^Version:[[:space:]]*\([0-9][^[:space:]]*\).*/\1/p' | head -n1)"
    run "$(echo "$n-$v" | tr '[:upper:]' '[:lower:]')" "$zip"
done
pkill -f "php -S [l1][o2][c7].*:8099" 2>/dev/null || true
echo
if [ ${#failed[@]} -gt 0 ]; then echo "Theme checks failed: ${failed[*]}"; exit 1; fi
echo "Theme checks passed: default ${ZIPS[*]:+and ${#ZIPS[@]} more}"
