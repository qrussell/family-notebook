#!/usr/bin/env bash
# Checks the licensing files (Cielo License SDK, cielo-license.json) and, when
# given, the release zips:
#
#   bin/check-license-json.sh
#   bin/check-license-json.sh --github dist/family-notebook.zip --wporg dist/wporg/family-notebook.zip
#
# cielo-license.json has two parts: "client" (the store's addresses and public
# key, read by the SDK on every site; download it again from the store's
# Licenses > Integrate page rather than editing it) and the store's product
# setup, which Licenses > Settings > Set up a product from GitHub reads back from
# this repo. The GitHub zip must carry the SDK and the file; the WordPress.org
# zip must carry neither, nor the Update URI: header or the store's text.
set -euo pipefail

cd "$(dirname "$0")/.."
FILE="cielo-license.json"
SLUG="family-notebook"
SDK_FILES="cielo-license.php class-cielo-license-sdk.php class-cielo-license-client.php README.md"

fail() { echo "$*" >&2; exit 1; }

[ -f "$FILE" ] || fail "$FILE is missing"
for f in $SDK_FILES; do
    [ -f "cielo-license/$f" ] || fail "cielo-license/$f is missing (copy the SDK folder from the store's Licenses > Integrate page)"
done

python3 - "$FILE" "$SLUG" <<'PY'
import base64, hashlib, json, re, sys

path, slug = sys.argv[1], sys.argv[2]
errors = []
with open(path, encoding="utf-8") as f:
    raw = f.read()
if len(raw.encode("utf-8")) > 65536:
    errors.append("larger than 64 KB (the server refuses it)")
try:
    data = json.loads(raw)
except ValueError as e:
    sys.exit(f"{path}: not valid JSON: {e}")
if not isinstance(data, dict):
    sys.exit(f"{path}: must be a JSON object")

known = {"slug", "name", "repo", "free_from", "free_until", "free_expires",
         "paid_expires", "sites", "buy_url", "woo_product_id", "price",
         "updates_from", "updates_url", "unlicensed", "features", "free_features",
         "trial_days", "grace_days", "ended", "addon_of", "usage_terms", "signed",
         "multisite", "betas", "plans", "client"}
for key in data:
    if key not in known:
        errors.append(f'unknown field "{key}" (Support ends, license keys and secrets never go here)')

if data.get("slug") != slug:
    errors.append(f'"slug" must be "{slug}" (the plugin folder; it can never change)')

def one_of(key, allowed):
    v = data.get(key, "")
    if v not in ("",) + allowed:
        errors.append(f'"{key}" must be one of {", ".join(allowed)}')

one_of("updates_from", ("github", "url", "server"))
one_of("unlicensed", ("nothing", "notify", "update"))
one_of("betas", ("beta_sites", "everyone", "off"))

# Quentin's rule: a license never changes how Family Notebook works.
if data.get("features", "full") != "full":
    errors.append('"features" must be "full": every feature works without a license')

repo = data.get("repo", "")
if repo and not re.fullmatch(r"[A-Za-z0-9_.\-]+/[A-Za-z0-9_.\-]+", repo):
    errors.append('"repo" must be owner/name, or "" for this repo')
for key in ("free_from", "free_until"):
    v = data.get(key, "")
    if v and not re.fullmatch(r"\d{4}-\d{2}-\d{2}", v):
        errors.append(f'"{key}" must be YYYY-MM-DD or ""')
for key in ("buy_url", "updates_url"):
    v = data.get(key, "")
    if v and not v.startswith("https://"):
        errors.append(f'"{key}" must start with https://')
for key in ("sites", "woo_product_id"):
    if key in data and (not isinstance(data[key], int) or data[key] < 0):
        errors.append(f'"{key}" must be a whole number, 0 or more')

plans = data.get("plans", {})
if not isinstance(plans, dict):
    errors.append('"plans" must be an object: { "<plan>": { ... } }')
    plans = {}
for name, plan in plans.items():
    if not re.fullmatch(r"[a-z0-9_\-]+", name):
        errors.append(f'plan "{name}": slug must be lower case letters, digits, - or _')
    if not isinstance(plan, dict):
        errors.append(f'plan "{name}" must be an object')
        continue
    for inc in plan.get("includes", ["updates"]):
        if inc not in ("updates", "templates", "addons", "support"):
            errors.append(f'plan "{name}": unknown include "{inc}"')

client = data.get("client")
if not isinstance(client, dict):
    errors.append('"client" is missing: download cielo-license.json from the store\'s Licenses > Integrate page')
    client = {}
servers = client.get("servers", [])
if not servers or not all(isinstance(s, str) and s.startswith("https://") and s.endswith("/cielo-licenses/v1/") for s in servers):
    errors.append('"client.servers" must list https://…/wp-json/cielo-licenses/v1/ addresses')
keys = client.get("public_keys", {})
if not isinstance(keys, dict) or not keys:
    errors.append('"client.public_keys" must hold the store\'s public key(s)')
    keys = {}
for kid, key in keys.items():
    try:
        rawkey = base64.b64decode(key, validate=True)
    except Exception:
        rawkey = b""
    if len(rawkey) != 32:
        errors.append(f'public key "{kid}" is not a base64 Ed25519 public key')
    elif hashlib.sha256(rawkey).hexdigest()[:16] != kid:
        errors.append(f'public key id "{kid}" does not match its key')
if client.get("premium_features"):
    errors.append('"client.premium_features" must stay empty: Family Notebook gates no features')
if client.get("closed_off"):
    errors.append('"client.closed_off" must stay empty: Family Notebook never stops working')
if client.get("local_mode", "full") != "full":
    errors.append('"client.local_mode" must be "full"')

if errors:
    print(f"{path}:", *errors, sep="\n  - ", file=sys.stderr)
    sys.exit(1)
print(f"{path} OK (slug {slug}, {len(plans)} plan(s), {len(servers)} server(s), key {', '.join(keys)})")
PY

while [ $# -gt 0 ]; do
    kind="$1"; zip="${2:?usage: $0 [--github <zip>] [--wporg <zip>]}"; shift 2
    list="$(unzip -Z1 "$zip")"
    case "$kind" in
        --github)
            for f in "$FILE" $(printf 'cielo-license/%s ' $SDK_FILES); do
                grep -qx "$SLUG/$f" <<<"$list" || fail "$zip is missing $SLUG/$f"
            done
            main="$(unzip -p "$zip" "$SLUG/$SLUG.php")"
            grep -q '^[ *]*Update URI:' <<<"$main" || fail "$zip: $SLUG.php has no Update URI: header"
            echo "$zip carries the SDK, $FILE and the Update URI: header"
            ;;
        --wporg)
            if grep -qE "(^|/)(cielo-license/|$FILE$|class-famnb-update-details\.php$)" <<<"$list"; then
                fail "$zip carries licensing files; the WordPress.org build must leave them out"
            fi
            main="$(unzip -p "$zip" "$SLUG/$SLUG.php")"
            readme="$(unzip -p "$zip" "$SLUG/readme.txt")"
            ! grep -q 'Update URI:' <<<"$main" || fail "$zip: $SLUG.php still has an Update URI: header"
            ! grep -qiE 'license server|licenses\.cielocloud|Licenses and updates' <<<"$readme" || fail "$zip: readme.txt still mentions the license store"
            echo "$zip leaves out the SDK, $FILE, the Update URI: header and the store text"
            ;;
        *) fail "unknown option $kind" ;;
    esac
done
