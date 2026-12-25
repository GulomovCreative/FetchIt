#!/usr/bin/env bash
#
# Check a MODX site with FetchIt installed over HTTP: the page renders the form
# and the script, and action.php answers submissions.
#
# Usage: smoke.sh <base url> <fixtures json from fixtures.php>
#
# The spam protection has to let these checks through: set
# fetchit.protection.min_time and fetchit.protection.rate_limit to 0 first,
# as CI does (the time and the limit are checked by protection.sh). Every
# submission carries the token of the form, the next one coming from the
# answer.
#
# REQUIRE_FORMIT=1 / REQUIRE_PDOTOOLS=1 fail the run when FormIt / pdoTools
# did not get installed. EXPECT_PACKAGE=<signature> checks that it is the
# newest FetchIt package installed.
#
# Every submission carries a fetchit_probe cookie. Whether cookies reach
# $_REQUEST depends on request_order, so the server should run with
# request_order=GPC for the cookie check to mean anything.

set -euo pipefail

base="${1:?base URL is required}"
fixtures="${2:?fixtures JSON is required}"
# shellcheck source=_build/ci/lib.sh
. "$(dirname "$0")/lib.sh"

modx="$(jq -r '.modx' <<< "$fixtures")"
custom="$(jq -r '.custom' <<< "$fixtures")"
unpublished="$(jq -r '.unpublished' <<< "$fixtures")"
shop="$(jq -r '.shop' <<< "$fixtures")"
closed="$(jq -r '.closed' <<< "$fixtures")"
api="$(jq -r '.api' <<< "$fixtures")"
probe="$(jq -r '.probe' <<< "$fixtures")"
formit="$(jq -r '.formit // empty' <<< "$fixtures")"
counter="$(jq -r '.counter' <<< "$fixtures")"
redirect="$(jq -r '.redirect' <<< "$fixtures")"
redirector="$(jq -r '.redirector' <<< "$fixtures")"
noisyredirector="$(jq -r '.noisyredirector' <<< "$fixtures")"
retryredirector="$(jq -r '.retryredirector' <<< "$fixtures")"
formitredirect="$(jq -r '.formitredirect // empty' <<< "$fixtures")"
mixed="$(jq -r '.mixed // empty' <<< "$fixtures")"
pdotools="$(jq -r '.pdotools // empty' <<< "$fixtures")"
fragment="$(jq -r '.fragment' <<< "$fixtures")"
host="$(jq -r '.host' <<< "$fixtures")"

echo "# Page with its own handler (id $custom)"
action="$(open_page "$custom")"
check "the form gets a data-fetchit key" test -n "$action"
check "the script is linked in <head>" grep -q 'components/fetchit/js/fetchit\.js?v=' "$jar.html"
check "the form carries its config" grep -q "data-fetchit-config=\"&#123;&quot;action&quot;:&quot;$action&quot;" "$jar.html"
check "the script gets the options to start the forms with" grep -q '<meta name="fetchit" data-class="FetchIt" content="{' "$jar.html"
check "the page has no inline code of FetchIt" page_lacks 'FetchItClass'

status="$(curl -s -o /dev/null -w '%{http_code}' "$base/assets/components/fetchit/action.php" || true)"
check "GET action.php redirects" test "$status" = 302

response="$(submit "$action" -F name=Ann -F email= -F "pageId=$custom")"
check "an invalid submission fails" json '.success == false' "$response"
check "the field error comes back" json '.data.email == "Email is required"' "$response"
check "the error of an array field comes back" json '.data.topics == "Pick a topic"' "$response"

response="$(submit "$action" -F name=Ann -F email=ann@example.com -F "pageId=$custom")"
check "a valid submission succeeds" json '.success == true and .message == "Thanks, ann@example.com"' "$response"
check "cookies do not reach the form fields" json '.data.cookies == []' "$response"

printf 'hello' > "$jar.upload"
response="$(submit "$action" -F email=ann@example.com -F "topics[]=news" -F "topics[]=events" \
    -F "attachment=@$jar.upload;filename=hello.txt" -F "pageId=$custom")"
check "array fields arrive as arrays" json '.data.topics == ["news", "events"]' "$response"
check "an uploaded file reaches the snippet" json '.data.file == "hello.txt:5"' "$response"

for asset in js/fetchit.min.js js/fetchit.d.ts; do
    status="$(curl -s -o /dev/null -w '%{http_code}' "$base/assets/components/fetchit/$asset" || true)"
    check "the package ships $asset" test "$status" = 200
done

response="$(submit 0123456789abcdef0123456789abcdef -F email=ann@example.com)"
check "an unknown action is refused" json '.success == false' "$response"

response="$(curl -fsS -H "Accept: application/json" -F email=a "$base/assets/components/fetchit/action.php" || true)"
check "a request without the action header is refused" json '.success == false' "$response"

response="$(submit ../../etc/passwd -F email=ann@example.com -F "pageId=$custom")"
check "a malformed action is refused" json '.success == false and (.message | test("not found"))' "$response"

# Over the default post_max_size (8M): PHP drops the whole body.
head -c 9437184 /dev/zero > "$jar.upload"
response="$(curl -sS -o - -w '\n%{http_code}' -H "X-FetchIt-Action: $action" -F "attachment=@$jar.upload" "$base/assets/components/fetchit/action.php" || true)"
check "a body over post_max_size gets a 413" test "$(tail -n1 <<< "$response")" = 413
check "... and an answer that says so" json '.success == false and (.message | test("too large"))' "$(sed '$d' <<< "$response")"

echo "# The page of the form (unpublished: id $unpublished)"
action="$(open_page "$custom")"
response="$(submit "$action" -F email=ann@example.com -F "pageId=$custom")"
check "the form is processed on its page" json ".data.page == $custom" "$response"
response="$(submit "$action" -F email=ann@example.com -F "pageId=$unpublished")"
check "a page the visitor may not open is not used" json '.success == true and .data.page == 0' "$response"

echo "# Pages of other contexts (open: id $shop, closed: id $closed)"
action="$(open_page "$shop&fetchit_ctx=shop")"
check "the page of the open context has the form" grep -q "&quot;pageId&quot;:${shop}[,}&]" "$jar.html"
response="$(submit "$action" -F email=ann@example.com -F "pageId=$shop")"
check "the form is processed on its page in its context" json ".data.page == $shop and .data.context == \"shop\" and .data.setting == \"shop\"" "$response"
if json '.data.session' "$response" > /dev/null; then
    response="$(submit "$action" -F email=ann@example.com -F "pageId=$closed")"
    check "a page of a closed context is not used" json '.success == true and .data.page == 0 and .data.context == "web" and .data.setting == null' "$response"
else
    # MODX checks no permissions without a session: anyone may open the page.
    echo "# No session, the check of the closed context is skipped"
fi
response="$(submit "$action" -F email=ann@example.com -F "pageId=$custom")"
check "a form of the context web is sent after that" json ".success == true and .data.page == $custom and .data.context == \"web\" and .data.setting == null" "$response"

if json '.data.session' "$response" > /dev/null; then
    echo "# A manager on the unpublished page"
    action="$(open_page "$custom&fetchit_login=1")"
    response="$(submit "$action" -F email=ann@example.com -F "pageId=$unpublished")"
    check "a page only the manager may open is used for the manager" json ".success == true and .data.user == 1 and .data.page == $unpublished" "$response"
    action="$(open_page "$custom&fetchit_login=0")"
    response="$(submit "$action" -F email=ann@example.com -F "pageId=$unpublished")"
    check "... and not after the manager logged out" json '.success == true and .data.user == 0 and .data.page == 0' "$response"
else
    echo "# No session, the check of the manager is skipped"
fi

echo "# A form loaded into another page (fragment $fragment, host $host)"
action="$(open_page "$fragment")"
check "the fragment has the form with its config" grep -q "data-fetchit-config=\"&#123;&quot;action&quot;:&quot;$action&quot;" "$jar.html"
check "the fragment gets no script" page_lacks '<script'
response="$(submit "$action" -F email=ann@example.com -F "pageId=$fragment")"
check "the form of the fragment is sent" json '.success == true and .message == "Thanks, ann@example.com"' "$response"
open_page "$host" > /dev/null
check "the host page links the script" grep -q 'components/fetchit/js/fetchit\.js?v=' "$jar.html"
check "the host page starts the forms" grep -q '<meta name="fetchit" ' "$jar.html"

echo "# The installed package"
check "the snippet and plugin in the database are FetchIt 4" json '.installed.elements == true' "$fixtures"
check "the dashboard widget is installed and shows its content" json '.installed.widget == true' "$fixtures"
if [ -n "${EXPECT_PACKAGE:-}" ]; then
    check "$EXPECT_PACKAGE is the newest installed package" json ".installed.package == \"$EXPECT_PACKAGE\"" "$fixtures"
fi

echo "# What bootstrap.php set up on MODX $modx (id $probe)"
expected="container=0 namespaced=0"
[ "$modx" = 3 ] && expected="container=1 namespaced=1"
open_page "$probe" > /dev/null
check "the page sees $expected" grep -q "<p id=\"probe\">$expected</p>" "$jar.html"

echo "# The FetchIt API of custom snippets on MODX $modx (id $api)"
action="$(open_page "$api")"
response="$(submit "$action" -F email=ann@example.com -F "pageId=$api")"
expected="1.x"
[ "$modx" = 3 ] && expected="3.x"
check "a snippet gets FetchIt as in FetchIt $expected" json ".success == true and .message == \"API $expected\" and .data.class == true" "$response"
check "1.x, 3.x and FetchIt::service() give one instance" json '.data.same == true' "$response"
check "the 3.x action property methods work" json '.data.props == true' "$response"

if [ -n "$pdotools" ]; then
    echo "# pdoTools: Fenom in an @FILE chunk (id $pdotools)"
    action="$(open_page "$pdotools")"
    check "the Fenom chunk is rendered" grep -q '<h2 class="fenom">Fenom works</h2>' "$jar.html"
    check "the @FILE form gets a data-fetchit key" test -n "$action"
    response="$(submit "$action" -F email=ann@example.com -F "pageId=$pdotools")"
    check "the @FILE form is sent" json '.success == true' "$response"
elif [ "${REQUIRE_PDOTOOLS:-}" = 1 ]; then
    fail "pdoTools is installed"
fi

echo "# Spam protection (id $custom)"
action="$(open_page "$custom")"
trap="$(trap_name)"
check "the form carries a token" test -s "$jar.token"
check "the form carries the trap" test -n "$trap"
check "the trap has no name autofill knows" lacks 'name="fetchit_website"' "$jar.html"
used="$(cat "$jar.token")"
response="$(submit "$action" -F email=ann@example.com -F "pageId=$custom")"
check "a token passes once" json '.success == true' "$response"
check "the service fields do not reach the snippet or \$_POST" json '.data.service == []' "$response"
check "the answer brings the next token" test "$(cat "$jar.token")" != "$used"
printf '%s' "$used" > "$jar.token"
response="$(submit "$action" -F email=ann@example.com -F "pageId=$custom")"
check "a used token is refused" json '.success == false' "$response"
check "... as a stale token" test "$(header x-fetchit-refused)" = token
check "... with a new token to send again" test -n "$(header x-fetchit-token)"
: > "$jar.token"
response="$(submit "$action" -F email=ann@example.com -F "pageId=$custom")"
check "a submission without a token is refused" json '.success == false' "$response"
check "... and gets no token" test -z "$(header x-fetchit-token)"
printf '%s' "${used%.*}.$(printf '0%.0s' $(seq 1 64))" > "$jar.token"
response="$(submit "$action" -F email=ann@example.com -F "pageId=$custom")"
check "a forged signature is refused and gets no token" test -z "$(header x-fetchit-token)"
action="$(open_page "$custom")"
response="$(submit "$action" -F email=ann@example.com -F "$trap=http://spam.example" -F "pageId=$custom")"
check "the trap gets a success that does not reach the snippet" json '.success == true and (.message | startswith("Thanks") | not)' "$response"
response="$(submit "$action" -F email=blocked@example.com -F "pageId=$custom")"
check "a plugin on OnFetchItBeforeProcess refuses" json '.success == false and .message == "Blocked by a plugin"' "$response"
check "... as a plugin" test "$(header x-fetchit-refused)" = plugin

echo "# A submission with retries (id $counter)"
action="$(open_page "$counter")"
check "the form gets the timeout and the retries" grep -q '&quot;retries&quot;:2' "$jar.html"
key="0f8fad5b-d9cb-469f-a165-$(printf '%012x' "$RANDOM$RANDOM")"
first="$(submit "$action" -H "X-FetchIt-Submission: $key" -F email=ann@example.com -F "pageId=$counter")"
check "the first attempt is processed" json '.success == true' "$first"
sent="$(cat "$jar.token")"
again="$(submit "$action" -H "X-FetchIt-Submission: $key" -F email=ann@example.com -F "pageId=$counter")"
check "the first attempt gave an answer" test -n "$first"
check "a retry gets the same answer without a second run" test "$again" = "$first"
check "a retry gets a new token" test -n "$(header x-fetchit-token)"
check "... not the one it sent" test "$(header x-fetchit-token)" != "$sent"
other="$(submit "$action" -H "X-FetchIt-Submission: 1b4e28ba-2fa1-41d2-883f-$(printf '%012x' "$RANDOM$RANDOM")" -F email=ann@example.com -F "pageId=$counter")"
check "another submission runs again" test "$(jq -r '.data.run' <<< "$other")" -gt "$(jq -r '.data.run' <<< "$first")"
valid="$(cat "$jar.token")"
: > "$jar.token"
response="$(submit "$action" -H "X-FetchIt-Submission: 6fa459ea-ee8a-4ca4-894e-$(printf '%012x' "$RANDOM$RANDOM")" -F email=ann@example.com -F "pageId=$counter")"
check "a submission key without a token is refused" json '.success == false' "$response"
printf '%s' "$valid" > "$jar.token"
response="$(submit "$action" -F email=ann@example.com -F "pageId=$counter")"
check "... and did not run the snippet" test "$(jq -r '.data.run' <<< "$response")" = "$(($(jq -r '.data.run' <<< "$other") + 1))"
check "OnFetchItAfterProcess fired once per run, not for the retry or the refusal" \
    test "$(($(jq -r '.data.after' <<< "$response") - $(jq -r '.data.after' <<< "$first")))" = 2
open_page "$counter" > /dev/null
curl -fsS -c "$jar" -b "$jar" -o /dev/null -F "fetchit_token=$(cat "$jar.token")" -F email=ann@example.com "$base/index.php?id=$counter" || true
action="$(open_page "$counter")"
other="$(submit "$action" -F email=ann@example.com -F "pageId=$counter")"
check "... and for a form sent without JavaScript" \
    test "$(($(jq -r '.data.after' <<< "$other") - $(jq -r '.data.after' <<< "$response")))" = 2

echo "# Redirect after a success (id $redirect)"
action="$(open_page "$redirect")"
response="$(submit "$action" -F email=ann@example.com -F "pageId=$redirect")"
check "the answer leads to the page of redirectTo" json ".success == true and (.redirect | test(\"(id=$custom([^0-9]|$)|fetchit-custom).*from=form\"))" "$response"

echo "# A snippet that redirects itself (id $redirector)"
action="$(open_page "$redirector")"
response="$(submit "$action" -F email=ann@example.com -F "pageId=$redirector")"
check "the redirect comes as an answer" json ".success == true and (.redirect | test(\"id=$custom([^0-9]|$)|fetchit-custom\"))" "$response"
check "with status 200" test "$(status)" = 200
check "without Location" test -z "$(header location)"

echo "# A snippet that prints before it redirects (id $noisyredirector)"
action="$(open_page "$noisyredirector")"
response="$(submit "$action" -F email=ann@example.com -F "pageId=$noisyredirector")"
check "the redirect comes as an answer after the output" json ".success == true and (.redirect | test(\"id=$custom([^0-9]|$)|fetchit-custom\"))" "$response"
check "with status 200" test "$(status)" = 200
check "without Location" test -z "$(header location)"

echo "# A snippet that redirects, with retries (id $retryredirector)"
action="$(open_page "$retryredirector")"
key="0f8fad5b-d9cb-469f-a165-$(printf '%012x' "$RANDOM$RANDOM")"
first="$(submit "$action" -H "X-FetchIt-Submission: $key" -F email=ann@example.com -F "pageId=$retryredirector")"
check "the redirect comes as an answer with the run" json '.success == true and (.redirect | test("run=[0-9]+"))' "$first"
again="$(submit "$action" -H "X-FetchIt-Submission: $key" -F email=ann@example.com -F "pageId=$retryredirector")"
check "a retry gets the same redirect without a second run" json ".success == true and .redirect == $(jq '.redirect' <<< "${first:-null}" 2> /dev/null || echo null)" "$again"
other="$(submit "$action" -H "X-FetchIt-Submission: 1b4e28ba-2fa1-41d2-883f-$(printf '%012x' "$RANDOM$RANDOM")" -F email=ann@example.com -F "pageId=$retryredirector")"
check "another submission runs it again" json ".success == true and .redirect != $(jq '.redirect' <<< "${first:-null}" 2> /dev/null || echo null)" "$other"

if [ -n "$formitredirect" ]; then
    echo "# FormIt with the redirect hook (id $formitredirect)"
    action="$(open_page "$formitredirect")"
    response="$(submit "$action" -F email=ann@example.com -F "pageId=$formitredirect")"
    check "FormIt's redirect comes as an answer with its message" json ".success == true and .message == \"Sent\" and (.redirect | test(\"id=$custom([^0-9]|$)|fetchit-custom\"))" "$response"
    check "with status 200" test "$(status)" = 200
fi

if [ -n "$formit" ]; then
    echo "# Page processed by FormIt (id $formit)"
    action="$(open_page "$formit")"
    check "the FormIt form gets a data-fetchit key" test -n "$action"
    # FormIt 5.2+ links its own AJAX script, whose action.php would process
    # the form without the protection; FetchIt turns it off.
    check "the AJAX script of FormIt is not linked" page_lacks 'formit/js/web/formit\.js\|Object\.assign(FormIt'

    response="$(submit "$action" -F name=Ann -F email=not-an-email -F "pageId=$formit")"
    check "FormIt rejects an invalid email" json '.success == false and (.data.email | length > 0)' "$response"

    response="$(submit "$action" -F name=Ann -F "pageId=$formit")"
    check "FormIt rejects a form without the required field" json '.success == false and (.data.email | length > 0)' "$response"

    response="$(submit "$action" -F name=Ann -F email=ann@example.com -F "pageId=$formit")"
    check "FormIt accepts a valid email" json '.success == true and .message == "Sent"' "$response"

    if [ -n "$mixed" ]; then
        echo "# A form of FormIt in its AJAX mode next to a FetchIt form (id $mixed)"
        open_page "$mixed" > /dev/null
        check "the AJAX script of FormIt is linked for its own form" grep -q 'formit/js/web/formit\.js' "$jar.html"
        check "the form of FormIt gets its own AJAX token" grep -q 'id="own" method="post" data-formit-ajax-token="[0-9a-f]\{32\}"' "$jar.html"
    fi

    echo "# A form sent without JavaScript (id $formit)"
    open_page "$formit" > /dev/null
    curl -fsS -c "$jar" -b "$jar" -o "$jar.html" -F name=Ann -F email=not-an-email "$base/index.php?id=$formit" || : > "$jar.html"
    check "the page renders after a POST without a token" grep -q 'data-fetchit="' "$jar.html"
    check "a POST without a token does not reach FormIt" lacks 'data-error="email">[^<]' "$jar.html"
    curl -fsS -c "$jar" -b "$jar" -o "$jar.html" -F "fetchit_token=$(cat "$jar.token")" \
        -F name=Ann -F email=not-an-email "$base/index.php?id=$formit" || : > "$jar.html"
    check "a POST with the token of the form reaches FormIt" grep -q 'data-error="email">[^<]' "$jar.html"
elif [ "${REQUIRE_FORMIT:-}" = 1 ]; then
    fail "FormIt is installed together with FetchIt"
else
    echo "# FormIt is not installed, its checks are skipped"
fi

finish
