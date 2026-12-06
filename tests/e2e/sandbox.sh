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

default_sp="$base/module.php/saml/sp/metadata/default-sp"
simulator="$base/module.php/ucoreleasetest/simulate"
released="$(dirname "$0")/released.php"

# Logs in as a user through an SP with a plain AuthnRequest and prints the SAMLResponse, or nothing if the access was denied
real_login() {
    local entity_id=$1 user=$2 jar request form page
    jar=$(mktemp)
    request=$(php "$released" request "$entity_id" "$base/module.php/saml/idp/singleSignOnService")
    form=$(curl -sS -b "$jar" -c "$jar" -L -o /dev/null -w '%{url_effective}' \
        "$base/module.php/saml/idp/singleSignOnService?SAMLRequest=$request")
    page=$(curl -sS -b "$jar" -c "$jar" -L "$form" --data-urlencode "username=$user" \
        --data-urlencode "password=${user}pass")
    rm -f "$jar"
    if grep -q '<h1>Access forbidden</h1>' <<< "$page"; then
        return 0
    fi
    sed -n 's/.*name="SAMLResponse" value="\([^"]*\)".*/\1/p' <<< "$page" | head -1 | grep . ||
        fail "$user at $entity_id: the real login ended neither in a response nor in a denial"
}

# The simulator's page for a demo user and an SP
simulate() {
    local entity_id=$1 user=$2 form csrf
    local -a fields
    form=$(fetch -G "$simulator" --data-urlencode "sp=$entity_id")
    csrf=$(sed -n 's/.*name="csrf" value="\([^"]*\)".*/\1/p' <<< "$form")
    [[ -n "$csrf" ]] || fail "no simulator form after the admin login"
    mapfile -d '' fields < <(php "$released" fields "$user")
    fetch "$simulator" --data-urlencode "csrf=$csrf" --data-urlencode "sp=$entity_id" "${fields[@]}"
}

# The demo's SPs and users, so adding one extends the comparison
mapfile -t sps < <(php "$released" sps)
sps+=("$default_sp")
mapfile -t users < <(php "$released" users)
[[ ${#sps[@]} -gt 1 && ${#users[@]} -gt 0 ]] || fail "the demo has no SPs or users to compare"

compared=0
for entity_id in "${sps[@]}"; do
    for user in "${users[@]}"; do
        simulated=$(simulate "$entity_id" "$user")
        saml_response=$(real_login "$entity_id" "$user")
        if [[ -z "$saml_response" ]]; then
            [[ -n "$(php "$released" denied <<< "$simulated")" ]] ||
                fail "$user at $entity_id: the real login was denied but the simulation released
$(php "$released" html <<< "$simulated")"
        else
            [[ -z "$(php "$released" denied <<< "$simulated")" ]] ||
                fail "$user at $entity_id: the simulation denied but the real login released
$(php "$released" saml <<< "$saml_response")"
            expected=$(php "$released" saml <<< "$saml_response")
            actual=$(php "$released" html <<< "$simulated")
            [[ "$actual" == "$expected" ]] || fail "$user at $entity_id: the attributes differ (< simulation, > real login)
$(diff <(echo "$actual") <(echo "$expected") || true)"
            sim_name_id=$(php "$released" nameid-html <<< "$simulated")
            real_name_id=$(php "$released" nameid-saml <<< "$saml_response")
            [[ -n "$sim_name_id" && -n "$real_name_id" ]] || fail "$user at $entity_id: no NameID to compare
simulation: '$sim_name_id', real login: '$real_name_id'"
            if [[ "${sim_name_id#*$'\t'}" == '*' ]]; then
                # A random value: the format is all that is comparable
                real_name_id="${real_name_id%%$'\t'*}"
                sim_name_id="${sim_name_id%%$'\t'*}"
            fi
            [[ "$sim_name_id" == "$real_name_id" ]] || fail "$user at $entity_id: the NameID differs
simulation: $sim_name_id
real login: $real_name_id"
        fi
        if [[ "$entity_id" == "$default_sp" && "$user" == student ]]; then
            [[ "$expected" == *'sandboxMarker=e2e-altered'* ]] || fail "the real login released no sandboxMarker: $expected"
            grep -Eq 'data-attribute="mail">.*urt-by"[^>]*>core:AttributeAlter \(42\)</a>' <<< "$simulated" || fail "the simulation does not name the filter"
            grep -Eq 'class="urt-step urt-o-[a-z]+"[^>]*><span class="urt-prio">42<' <<< "$simulated" || fail "the trace has no step for the filter"
        fi
        compared=$((compared + 1))
    done
done
echo "e2e: $compared logins match the simulator"

# The filter test runs a pasted filter alone on the same layout
tester="$base/module.php/ucoreleasetest/simulate/filter"
filter_form=$(fetch -G "$tester" --data-urlencode "sp=$default_sp")
filter_csrf=$(sed -n 's/.*name="csrf" value="\([^"]*\)".*/\1/p' <<< "$filter_form")
[[ -n "$filter_csrf" ]] || fail "no filter test form after the admin login"
tested=$(fetch "$tester" --data-urlencode "csrf=$filter_csrf" --data-urlencode "sp=$default_sp" \
    --data-urlencode 'config={"class": "core:AttributeAdd", "marker": ["yes"]}' \
    --data-urlencode 'attributes[0][name]=uid' --data-urlencode 'attributes[0][values]=student')
grep -Eq 'urt-verdict--ok' <<< "$tested" || fail "the filter test has no verdict"
grep -Eq 'urt-diff--add" data-attribute="marker"' <<< "$tested" || fail "the filter test does not show the attribute the filter added"

# Without the admin session the page goes to the login form
rm -f "$jar"
anonymous=$(fetch -L "$base/module.php/ucoreleasetest/rules")
if grep -q 'sandboxMarker' <<< "$anonymous" || ! grep -q 'name="password"' <<< "$anonymous"; then
    fail "the rules view is reachable without the admin login"
fi

echo "e2e: ok"
