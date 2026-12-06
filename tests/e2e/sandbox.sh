#!/bin/bash
# Logs in as admin, checks the rules view lists the filters of sandbox/config and that the simulator releases what a
# real login does: vendor/bin/sandbox up first.
set -euo pipefail

base="${SANDBOX_URL:-http://localhost:${SANDBOX_PORT:-8080}}/simplesaml"
jar=$(mktemp)
trap 'rm -f "$jar"' EXIT
fetch() { curl -fsS -b "$jar" -c "$jar" "$@"; }
fail() { echo "e2e: $1" >&2; exit 1; }

form=$(fetch -L -o /dev/null -w '%{url_effective}' "$base/module.php/ucoreleasetest/rules")
page=$(fetch -L "$form" --data-urlencode username=admin --data-urlencode password=admin)

grep -q 'class="urt-tab"' <<< "$page" || fail "no rules view after the admin login"
grep -q 'ucoreleasetest/simulate/filter' <<< "$page" || fail "the tabs do not link the filter test"
for expected in 'urt-prio" title="[^"]*">41<' 'urt-prio" title="[^"]*">42<' 'urt-card-title--class">core:AttributeAlter<' \
    '<dt>sandboxMarker</dt>'; do
    grep -q "$expected" <<< "$page" || fail "the rules view does not list '$expected'"
done

grep -q 'ucoreleasetest/rules' <<< "$(fetch "$base/module.php/admin/")" || fail "no rules view in the admin menu"

# The simulator, for the sandbox's student and its own SP, must release what a real login through that SP does
sp="$base/module.php/saml/sp/metadata/default-sp"
simulator="$base/module.php/ucoreleasetest/simulate"
sim_form=$(fetch -G "$simulator" --data-urlencode "sp=$sp")
csrf=$(sed -n 's/.*name="csrf" value="\([^"]*\)".*/\1/p' <<< "$sim_form")
[[ -n "$csrf" ]] || fail "no simulator form after the admin login"
simulated=$(fetch "$simulator" --data-urlencode "csrf=$csrf" --data-urlencode "sp=$sp" \
    --data-urlencode 'attributes[0][name]=uid' --data-urlencode 'attributes[0][values]=student' \
    --data-urlencode 'attributes[1][name]=mail' --data-urlencode 'attributes[1][values]=student@example.org' \
    --data-urlencode 'attributes[2][name]=eduPersonAffiliation' \
    --data-urlencode "attributes[2][values]=$(printf 'member\nstudent')")
grep -Eq 'data-attribute="mail">.*urt-by"[^>]*>core:AttributeAlter \(42\)</a>' <<< "$simulated" || fail "the simulation does not name the filter"
grep -Eq 'class="urt-step urt-o-[a-z]+"[^>]*><span class="urt-prio">42<' <<< "$simulated" || fail "the trace has no step for the filter"

# The filter test runs a pasted filter alone on the same layout
tester="$base/module.php/ucoreleasetest/simulate/filter"
filter_form=$(fetch -G "$tester" --data-urlencode "sp=$sp")
filter_csrf=$(sed -n 's/.*name="csrf" value="\([^"]*\)".*/\1/p' <<< "$filter_form")
[[ -n "$filter_csrf" ]] || fail "no filter test form after the admin login"
tested=$(fetch "$tester" --data-urlencode "csrf=$filter_csrf" --data-urlencode "sp=$sp" \
    --data-urlencode 'config={"class": "core:AttributeAdd", "marker": ["yes"]}' \
    --data-urlencode 'attributes[0][name]=uid' --data-urlencode 'attributes[0][values]=student')
grep -Eq 'urt-verdict--ok' <<< "$tested" || fail "the filter test has no verdict"
grep -Eq 'urt-diff--add" data-attribute="marker"' <<< "$tested" || fail "the filter test does not show the attribute the filter added"

login_jar=$(mktemp)
trap 'rm -f "$jar" "$login_jar"' EXIT
login() { curl -fsS -b "$login_jar" -c "$login_jar" "$@"; }
login_form=$(login -L -o /dev/null -w '%{url_effective}' -G "$base/module.php/saml/sp/login/default-sp" \
    --data-urlencode "ReturnTo=$base/module.php/core/welcome")
response_page=$(login -L "$login_form" --data-urlencode username=student --data-urlencode password=studentpass)
saml_response=$(sed -n 's/.*name="SAMLResponse" value="\([^"]*\)".*/\1/p' <<< "$response_page" | head -1)
[[ -n "$saml_response" ]] || fail "the student login through the sandbox SP returned no SAMLResponse"

released="$(dirname "$0")/released.php"
expected=$(php "$released" saml <<< "$saml_response")
actual=$(php "$released" html <<< "$simulated")
[[ "$expected" == *'sandboxMarker=e2e-altered'* ]] || fail "the real login released no sandboxMarker: $expected"
[[ "$actual" == "$expected" ]] || fail "the simulation released
$actual
but the real login released
$expected"

# Without the admin session the page goes to the login form
rm -f "$jar"
anonymous=$(fetch -L "$base/module.php/ucoreleasetest/rules")
if grep -q 'sandboxMarker' <<< "$anonymous" || ! grep -q 'name="password"' <<< "$anonymous"; then
    fail "the rules view is reachable without the admin login"
fi

echo "e2e: ok"
