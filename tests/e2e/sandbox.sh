#!/bin/bash
# Logs in as admin and checks the rules view lists the filters of sandbox/config: vendor/bin/sandbox up first.
set -euo pipefail

base="${SANDBOX_URL:-http://localhost:${SANDBOX_PORT:-8080}}/simplesaml"
jar=$(mktemp)
trap 'rm -f "$jar"' EXIT
fetch() { curl -fsS -b "$jar" -c "$jar" "$@"; }
fail() { echo "e2e: $1" >&2; exit 1; }

form=$(fetch -L -o /dev/null -w '%{url_effective}' "$base/module.php/ucoreleasetest/rules")
page=$(fetch -L "$form" --data-urlencode username=admin --data-urlencode password=admin)

grep -q '<select name="sp"' <<< "$page" || fail "no rules view after the admin login"
for expected in 'Sandbox marker' 'Sandbox marker altered' 'core:AttributeAlter' 'sandboxMarker'; do
    grep -q "$expected" <<< "$page" || fail "the rules view does not list '$expected'"
done

grep -q 'ucoreleasetest/rules' <<< "$(fetch "$base/module.php/admin/")" || fail "no rules view in the admin menu"

# Without the admin session the page goes to the login form
rm -f "$jar"
anonymous=$(fetch -L "$base/module.php/ucoreleasetest/rules")
if grep -q 'Sandbox marker' <<< "$anonymous" || ! grep -q 'name="password"' <<< "$anonymous"; then
    fail "the rules view is reachable without the admin login"
fi

echo "e2e: ok"
