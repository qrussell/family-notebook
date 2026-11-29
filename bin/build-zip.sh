#!/usr/bin/env bash
# Build the installable plugin zip: dist/family-notebook.zip
#
#   bin/build-zip.sh            # npm ci + npm run build, then zip
#   bin/build-zip.sh --no-npm   # zip the existing build/ folder as-is
#
# Also writes dist/release-notes.md from the matching "## x.y.z" section of
# CHANGELOG.md (falling back to the "= x.y.z =" entry in readme.txt). GitLab
# and GitHub both publish that file, so their release notes are identical. If RELEASE_TAG (e.g. v1.1.5) is set, the script fails
# unless it matches the Version: header in family-notebook.php.
set -euo pipefail

cd "$(dirname "$0")/.."
SLUG="family-notebook"

VERSION="$(sed -n 's/^[ *]*Version:[[:space:]]*\([0-9][^[:space:]]*\).*/\1/p' "$SLUG.php" | head -n1)"
if [ -z "$VERSION" ]; then
    echo "Could not read Version: from $SLUG.php" >&2
    exit 1
fi

if [ -n "${RELEASE_TAG:-}" ] && [ "${RELEASE_TAG#v}" != "$VERSION" ]; then
    echo "Tag $RELEASE_TAG does not match plugin version $VERSION in $SLUG.php" >&2
    exit 1
fi

if [ "${1:-}" != "--no-npm" ]; then
    npm ci --no-audit --no-fund
    npm run build
fi

if [ ! -f build/index.js ] || [ ! -f build/index.asset.php ]; then
    echo "build/ is missing; run npm run build first" >&2
    exit 1
fi

rm -rf dist
STAGE="dist/stage/$SLUG"
mkdir -p "$STAGE"

# Everything WordPress needs at runtime, and nothing else (no src/, node_modules/).
cp "$SLUG.php" uninstall.php readme.txt LICENSE starter-kit.json "$STAGE/"
[ -f readme.md ] && cp readme.md "$STAGE/"
cp -R build assets "$STAGE/"
[ -d languages ] && cp -R languages "$STAGE/"

( cd dist/stage && zip -qr "../$SLUG.zip" "$SLUG" )
rm -rf dist/stage

# Release notes: this version's section of CHANGELOG.md ("## 1.1.5" or
# "## 1.1.5 (date)"), else its "= 1.1.5 =" block in readme.txt.
VRE="$(printf '%s' "$VERSION" | sed 's/\./\\./g')"
if [ -f CHANGELOG.md ]; then
    awk -v v="$VRE" '
        $0 ~ "^## +" v "([^0-9.]|$)" { grab = 1; next }
        grab && /^## / { exit }
        grab { sub(/^### /, "## "); print }
    ' CHANGELOG.md | sed '/./,$!d' > dist/release-notes.md
fi
if [ ! -s dist/release-notes.md ]; then
    awk -v v="$VRE" '
        $0 ~ "^= *" v " *=" { grab = 1; next }
        grab && /^= .* =/ { exit }
        grab && /^== / { exit }
        grab { print }
    ' readme.txt | sed '/./,$!d' > dist/release-notes.md
fi
if [ ! -s dist/release-notes.md ]; then
    echo "Release $VERSION" > dist/release-notes.md
fi

echo "Built dist/$SLUG.zip (version $VERSION)"
