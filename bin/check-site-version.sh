#!/usr/bin/env bash
# Fails when the version on the website (docs/index.html, <html data-version>)
# differs from the newest vX.Y.Z tag. The page is bumped in its own MR right
# after a release is tagged (see docs/RELEASING.md), never before.
set -euo pipefail
cd "$(dirname "$0")/.."

PAGE="$(sed -n 's/.*<html[^>]*data-version="\([^"]*\)".*/\1/p' docs/index.html | head -n1)"
git fetch --tags --quiet 2>/dev/null || true
TAG="$(git tag -l 'v*' --sort=-v:refname | head -n1)"
TAG="${TAG#v}"

if [ -z "$PAGE" ] || [ -z "$TAG" ]; then
    echo "Could not read the page version ('$PAGE') or the latest tag ('$TAG')." >&2
    exit 1
fi
if [ "$PAGE" != "$TAG" ]; then
    echo "docs/index.html shows $PAGE but the latest release tag is v$TAG. Update data-version on <html>." >&2
    exit 1
fi
GUIDE="$(sed -n 's/.*<html[^>]*data-version="\([^"]*\)".*/\1/p' docs/guide/index.html | head -n1)"
if [ "$GUIDE" != "$PAGE" ]; then
    echo "docs/guide/index.html shows '$GUIDE' but docs/index.html shows $PAGE. Run: python3 bin/build-guide-page.py" >&2
    exit 1
fi
echo "Website version $PAGE (home page and user guide) matches the latest tag."
