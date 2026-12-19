#!/usr/bin/env bash
# Checks cielo-license.json, the file the Cielo License Server reads from this
# repo's GitHub default branch (Licenses > Settings > Set up a product from
# GitHub > Fill in from GitHub). The store, not WordPress sites, uses it, so it
# must also stay out of the release zips.
#
#   bin/check-license-json.sh                 # check the file
#   bin/check-license-json.sh dist/a.zip ...  # also check these zips leave it out
set -euo pipefail

cd "$(dirname "$0")/.."
FILE="cielo-license.json"
SLUG="family-notebook"

[ -f "$FILE" ] || { echo "$FILE is missing" >&2; exit 1; }

python3 - "$FILE" "$SLUG" <<'PY'
import json, re, sys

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
         "paid_expires", "sites", "buy_url", "woo_product_id", "updates_from",
         "updates_url", "unlicensed", "betas", "plans"}
for key in data:
    if key not in known:
        errors.append(f'unknown field "{key}" (the server ignores it; Support ends, keys and secrets never go here)')

if data.get("slug") != slug:
    errors.append(f'"slug" must be "{slug}" (the plugin slug the license client sends; it can never change)')

def one_of(key, allowed):
    v = data.get(key, "")
    if v not in ("",) + allowed:
        errors.append(f'"{key}" must be one of {", ".join(allowed)}')

one_of("updates_from", ("github", "url", "server"))
one_of("unlicensed", ("nothing", "notify", "update"))
one_of("betas", ("beta_sites", "everyone", "off"))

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
if data.get("updates_from") == "url" and not data.get("updates_url"):
    errors.append('"updates_from": "url" needs "updates_url" (a latest.json address)')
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
    if not isinstance(plan.get("woo_product_id", 0), int):
        errors.append(f'plan "{name}": "woo_product_id" must be a number (leave it 0)')

if errors:
    print(f"{path}:", *errors, sep="\n  - ", file=sys.stderr)
    sys.exit(1)
print(f"{path} OK (slug {slug}, {len(plans)} plan(s))")
PY

for zip in "$@"; do
    if unzip -Z1 "$zip" | grep -q "cielo-license\.json$"; then
        echo "$zip contains $FILE; it is for the store only and must stay out of release zips" >&2
        exit 1
    fi
    echo "$zip leaves out $FILE"
done
