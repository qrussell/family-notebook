#!/usr/bin/env bash
# Builds a throwaway WordPress (SQLite, served by php -S on :8099) with Family Notebook
# from this working copy, for the tests in this folder.
#   tests/site/setup-site.sh                             # default theme, site in /tmp/famnb-site
#   THEME_ZIP=/path/Divi.zip tests/site/setup-site.sh    # installs and activates that theme
# Needs php 8.x (sqlite3, gd, zip, mbstring, xml), git, unzip. WordPress comes from its
# GitHub mirror, because wordpress.org downloads are often blocked in cloud sandboxes.
# The plugin is used as committed: build/ must be current (npm run build).
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"; REPO="$(cd "$HERE/../.." && pwd)"
ROOT="${SITE_ROOT:-/tmp/famnb-site}"; WP_TAG="${WP_TAG:-7.2}"; SQLITE_TAG="${SQLITE_TAG:-v2.2.15}"
pkill -f "php -S [l1][o2][c7].*:8099" 2>/dev/null || true
rm -rf "$ROOT"; mkdir -p "$ROOT"; cd "$ROOT"
git -c advice.detachedHead=false clone -q --depth 1 --branch "$WP_TAG" https://github.com/WordPress/WordPress.git site
# sqlite-database-integration main is a monorepo now; the v2.2.15 tag is the plain plugin.
git -c advice.detachedHead=false clone -q --depth 1 --branch "$SQLITE_TAG" https://github.com/WordPress/sqlite-database-integration.git sqlite
cp -rL sqlite site/wp-content/plugins/sqlite-database-integration
sed -e "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#$ROOT/site/wp-content/plugins/sqlite-database-integration#; s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#" sqlite/db.copy > site/wp-content/db.php
mkdir -p site/wp-content/database site/wp-content/mu-plugins
cp "$HERE/mail-log.php" site/wp-content/mu-plugins/famnb-test-mail-log.php
cp "$HERE/steady-login.php" site/wp-content/mu-plugins/famnb-test-steady-login.php
sed "s#__ROOT__#$ROOT/site#" "$HERE/wp-config.php" > site/wp-config.php
sed "s#__ROOT__#$ROOT/site#" "$HERE/router.php" > router.php
(cd "$REPO" && bin/build-zip.sh --no-npm >/dev/null)
unzip -q -o "$REPO/dist/family-notebook.zip" -d site/wp-content/plugins
THEME=""
if [ -n "${THEME_ZIP:-}" ]; then
    THEME="$(unzip -Z1 "$THEME_ZIP" | sed -n '1s#/.*##p')"
    unzip -q -o "$THEME_ZIP" -d site/wp-content/themes
fi
SITE="$ROOT/site" php "$HERE/install.php"
SITE="$ROOT/site" CREDS="$ROOT/creds.json" THEME="$THEME" php "$HERE/setup.php"
# 127.0.0.1, not localhost: php -S binds only the first address (::1 on some systems), and
# Node's fetch then fails on 127.0.0.1. Browsers try both.
nohup php -S 127.0.0.1:8099 -t site router.php > "$ROOT/server.log" 2>&1 &
for _ in $(seq 1 30); do curl -s -o /dev/null http://localhost:8099/wp-login.php && break; sleep 0.5; done
echo "Site: http://localhost:8099 (admin / admin-pass-123). Credentials for tests: $ROOT/creds.json"
