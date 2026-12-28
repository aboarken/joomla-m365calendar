#!/usr/bin/env bash
#
# Integration test: installs Joomla into a scratch directory, installs the
# built package with Joomla's own installer, runs tests/Integration/smoke.php
# inside that site, checks pages and feeds over HTTP, then uninstalls the
# package and checks that everything is removed.
#
#   DB_TYPE=mysqli|pgsql DB_HOST=127.0.0.1 DB_USER=joomla DB_PASS=joomla DB_NAME=joomla_it \
#   JOOMLA_VERSION=5.4.12 tests/Integration/run.sh
#
# Optional: JOOMLA_ZIP (local Joomla full package instead of downloading),
# WORKDIR (default: a new temp dir), PORT (default 8089), PACKAGE_ZIP,
# UPGRADE_FROM_ZIP (an older package zip to install first, to test upgrading),
# ALLOW_CORE_NOTICES=1 (for PHP versions that Joomla itself is not yet clean
# on: PHP warnings and deprecations from Joomla's own files are tolerated,
# anything from this extension's files and every fatal error still fails),
# KEEP_SITE=1 (stop before the uninstall and keep the site for a manual look).
#
# The database must be empty; it is filled with a disposable Joomla site.
#
# Copyright (C) 2026 M365 Integration contributors
# License GNU General Public License version 2 or later; see LICENSE.txt

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
JOOMLA_VERSION="${JOOMLA_VERSION:-5.4.12}"
DB_TYPE="${DB_TYPE:-mysqli}"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_USER="${DB_USER:-joomla}"
DB_PASS="${DB_PASS:-joomla}"
DB_NAME="${DB_NAME:-joomla_it}"
PORT="${PORT:-8089}"
ALLOW_CORE_NOTICES="${ALLOW_CORE_NOTICES:-0}"
# Paths of this extension inside a Joomla site.
OWN_FILES='com_m365integration|m365graph|m365integrationsync|pkg_m365integration|m365calendar'
WORKDIR="${WORKDIR:-$(mktemp -d)}"
SITE="$WORKDIR/site"
BASE="http://127.0.0.1:$PORT"
SERVER_PID=""

cleanup() { [ -n "$SERVER_PID" ] && kill "$SERVER_PID" 2>/dev/null || true; }
trap cleanup EXIT

fail() { echo "FAILED: $*" >&2; [ -f "$WORKDIR/php.log" ] && tail -20 "$WORKDIR/php.log" >&2; exit 1; }
ok() { echo "  ok  $*"; }

# --- Package ---------------------------------------------------------------
if [ -z "${PACKAGE_ZIP:-}" ]; then
  php "$ROOT/build/build.php" > /dev/null
  VERSION="$(php -r 'echo (string) simplexml_load_file($argv[1])->version;' "$ROOT/src/pkg/pkg_m365integration.xml")"
  PACKAGE_ZIP="$ROOT/dist/pkg_m365integration-$VERSION.zip"
fi
# Joomla unpacks next to the zip, so install from a copy in the work dir.
cp "$PACKAGE_ZIP" "$WORKDIR/pkg_m365integration.zip"

# --- Joomla ----------------------------------------------------------------
if [ -z "${JOOMLA_ZIP:-}" ]; then
  JOOMLA_ZIP="$WORKDIR/joomla.zip"
  curl -fsSL -o "$JOOMLA_ZIP" "https://github.com/joomla/joomla-cms/releases/download/$JOOMLA_VERSION/Joomla_$JOOMLA_VERSION-Stable-Full_Package.zip"
fi

mkdir -p "$SITE"
unzip -q -o "$JOOMLA_ZIP" -d "$SITE"
cd "$SITE"

echo "Joomla $JOOMLA_VERSION on $DB_TYPE"
php installation/joomla.php install --site-name="M365 IT" --admin-user="Admin" --admin-username=admin \
  --admin-password='Integr4tion!Test-pw' --admin-email=admin@example.org \
  --db-type="$DB_TYPE" --db-host="$DB_HOST" --db-user="$DB_USER" --db-pass="$DB_PASS" --db-name="$DB_NAME" \
  --db-prefix=it_ --db-encryption=0 --public-folder="" -n > "$WORKDIR/install.log" 2>&1 || { cat "$WORKDIR/install.log"; fail "Joomla installation"; }
ok "Joomla installed"

# PHP's built-in server needs an explicit site URL; show all PHP errors.
# With ALLOW_CORE_NOTICES Joomla must not print errors into pages (its own
# notices would break the session headers), so PHP's settings are used and
# everything is written to the log instead.
REPORTING=maximum; [ "$ALLOW_CORE_NOTICES" = 1 ] && REPORTING=default
sed -i "s#public \$live_site = '';#public \$live_site = '$BASE';#; s/public \$error_reporting = '[a-z]*'/public \$error_reporting = '$REPORTING'/" configuration.php
CLI=(php cli/joomla.php "--live-site=$BASE/")

# Optional: install an older release first, so the next step is a real upgrade.
if [ -n "${UPGRADE_FROM_ZIP:-}" ]; then
  cp "$UPGRADE_FROM_ZIP" "$WORKDIR/pkg_old.zip"
  "${CLI[@]}" extension:install --path="$WORKDIR/pkg_old.zip" > "$WORKDIR/ext-old.log" 2>&1 || { cat "$WORKDIR/ext-old.log"; fail "installation of the older package"; }
  grep -q "installed successfully" "$WORKDIR/ext-old.log" || { cat "$WORKDIR/ext-old.log"; fail "installation of the older package"; }
  ok "older package installed first ($(basename "$UPGRADE_FROM_ZIP"))"

  # Up to 0.2.3 the extension was called pkg_m365calendar: give it data to migrate.
  if [ -d "$SITE/administrator/components/com_m365calendar" ]; then
    php "$ROOT/tests/Integration/seed_legacy.php" "$SITE" || fail "filling the old extension with data"
    LEGACY=1
  fi
fi

"${CLI[@]}" extension:install --path="$WORKDIR/pkg_m365integration.zip" > "$WORKDIR/ext-install.log" 2>&1 || { cat "$WORKDIR/ext-install.log"; fail "package installation"; }
grep -q "installed successfully" "$WORKDIR/ext-install.log" || { cat "$WORKDIR/ext-install.log"; fail "package installation"; }
ok "package installed by Joomla's installer"

if [ "${LEGACY:-0}" = 1 ]; then
  php -d error_reporting=-1 -d display_errors=1 "$ROOT/tests/Integration/migrated.php" "$SITE" || fail "migration from pkg_m365calendar"
fi

# Installing the same package again is the update path.
"${CLI[@]}" extension:install --path="$WORKDIR/pkg_m365integration.zip" > "$WORKDIR/ext-update.log" 2>&1 || { cat "$WORKDIR/ext-update.log"; fail "package update"; }
grep -q "installed successfully" "$WORKDIR/ext-update.log" || { cat "$WORKDIR/ext-update.log"; fail "package update"; }
ok "package installed again (update path)"

# --- In-site smoke test ----------------------------------------------------
php -d error_reporting=-1 -d display_errors=1 "$ROOT/tests/Integration/smoke.php" "$SITE" 2>&1 | tee "$WORKDIR/smoke.log"
# PHP warnings or deprecations raised by this extension's own files fail the test on every PHP version.
if grep -aE "(Warning|Deprecated|Notice): .*($OWN_FILES)" "$WORKDIR/smoke.log" > /dev/null; then fail "PHP notices from this extension in the smoke test"; fi

# --- HTTP checks -----------------------------------------------------------
# Normally errors are also printed into the page, where the checks below find
# them; with ALLOW_CORE_NOTICES they only go to the log, which is filtered.
DISPLAY_ERRORS=1; [ "$ALLOW_CORE_NOTICES" = 1 ] && DISPLAY_ERRORS=0
php -d error_reporting=-1 -d display_errors="$DISPLAY_ERRORS" -d log_errors=1 -d error_log="$WORKDIR/php.log" -S "127.0.0.1:$PORT" -t "$SITE" > "$WORKDIR/server.log" 2>&1 &
SERVER_PID=$!
for _ in $(seq 1 50); do curl -fs -o /dev/null "$BASE/index.php" && break; sleep 0.2; done

echo "HTTP"
get() { curl -s -o "$WORKDIR/body" -D "$WORKDIR/headers" -w '%{http_code}' "$@"; }
expect() { local want="$1" what="$2"; shift 2; local got; got="$(get "$@")"; [ "$got" = "$want" ] || fail "$what: expected HTTP $want, got $got"; ok "$what ($got)"; }
has() { grep -qaF -- "$1" "$WORKDIR/body" || fail "$2"; ok "$2"; }
hasnt() { if grep -qaF -- "$1" "$WORKDIR/body"; then fail "$2"; fi; ok "$2"; }
noerrors() { if grep -qE '(Fatal error|Warning|Notice|Deprecated)</b>:|Uncaught|An error has occurred' "$WORKDIR/body"; then fail "PHP error on $1"; fi; }

if [ "${LEGACY:-0}" = 1 ]; then
  expect 200 "migrated menu item still opens at its old address" "$BASE/index.php/legacy-events"
  noerrors "migrated calendar page"
  has 'm365integration-filters' "migrated page is rendered by the new component"
fi

ALL='filter_month=0&filter_year=0'
PREV_MONTH="$(php -r 'echo (new DateTimeImmutable("first day of last month", new DateTimeZone("UTC")))->format("Y-m");')"
NEXT_MONTH="$(php -r 'echo (new DateTimeImmutable("first day of next month", new DateTimeZone("UTC")))->format("Y-m");')"

expect 200 "calendar page, all events" "$BASE/index.php/smoke-events?$ALL"
noerrors "calendar page, all events"
has "Board meeting; budget, Q4 (moved)" "list shows a synced event"
has "&lt;script&gt;alert(1)&lt;/script&gt;" "hostile subject is escaped"
hasnt "<script>alert(1)</script>" "hostile subject is not output raw"
hasnt "Staff only event" "guest does not see the Registered calendar"
has "Holiday" "all events: other years are listed"
hasnt 'm365integration-period-prev' "all events: no Previous / Next month"
has 'm365integration-filter-clear' "\"Clear filters\" brings back this month"
EVENT_URL="$(grep -oE 'href="[^"]*smoke-events/[0-9]+"' "$WORKDIR/body" | head -1 | cut -d'"' -f2)"
[ -n "$EVENT_URL" ] || fail "no event link on the calendar page"

expect 200 "calendar page" "$BASE/index.php/smoke-events"
noerrors "calendar page"
has "This month event" "the list opens on this month"
hasnt "Last month event" "last month is not listed"
hasnt "Next month event" "next month is not listed"
hasnt "Holiday" "other years are not listed"
has "month=$PREV_MONTH\"" "Previous month link"
has "month=$NEXT_MONTH\"" "Next month link"
hasnt 'm365integration-period-today' "no \"This month\" link on this month"
has "<option value=\"$(date -u +%-m)\" selected>" "Month field shows this month"
has "<option value=\"$(date -u +%Y)\" selected>" "Year field shows this year"
has 'name="mode"' "List / Month is a field of the filter box"
hasnt 'name="filter_type"' "the Type filter is gone"
has 'name="filter_month"' "Month field in the filter box"
has 'name="filter_year"' "Year field in the filter box"
has '<option value="2031">2031</option>' "Year field offers the years of the stored events"
hasnt 'name="filter_from"' "From / To are hidden unless the menu item shows them"
hasnt 'name="list_sort"' "there is no Sort by field"
[ "$(grep -o 'for="m365integration-filter-' "$WORKDIR/body" | wc -l)" = 7 ] || fail "expected seven filter fields"
has 'm365integration-filter-cols: 4"' "seven filter fields are laid out on two rows"
has 'data-m365integration-autosubmit' "filter fields are applied on change (no buttons)"
has 'com_m365integration/js/site' "page script loaded through the asset manager"
hasnt 'm365integration-filter-clear' "no \"Clear filters\" link while no filter is set"
hasnt 'btn-group' "no separate List / Month buttons when the filter box is shown"
has 'rel="canonical"' "canonical link"
has 'application/ld+json' "structured data"
has 'media/com_m365integration/css/site' "component stylesheet loaded through the asset manager"
has 'm365integration-design-classic m365integration-d-buttons-soft m365integration-d-cards-classic m365integration-d-filters-classic m365integration-d-month-classic' \
  "without saved options the page is classic with round buttons"
has 'class="m365integration-date-day"' "event cards carry the date tile"
hasnt 'm365integration-highlight' "no second colour is set until one is chosen"
hasnt '&amp;amp;' "URLs are escaped exactly once"

expect 200 "event page" "$BASE$EVENT_URL"
noerrors "event page"
has 'm365integration-btn-main' "the event page has its main button"
has 'm365integration-design-classic m365integration-d-buttons-soft' "the event page carries the design classes"
expect 404 "unknown event" "$BASE/index.php/smoke-events/99999999"
expect 200 "second calendar menu item" "$BASE/index.php/smoke-personal"
has 'href="/index.php/smoke-personal/' "event links stay on their own menu item"
[ "$(grep -o 'for="m365integration-filter-' "$WORKDIR/body" | wc -l)" = 4 ] || fail "expected four filter fields"
has 'm365integration-filter-cols: 4"' "four filter fields are laid out on one row"
has 'm365integration-design-bold m365integration-d-buttons-bold m365integration-d-cards-bold m365integration-d-filters-bold m365integration-d-month-soft' \
  "a design is chosen for the page and for single parts"
has '--m365integration-highlight:#2b6843;--m365integration-on-highlight:#ffffff;' "the second colour comes with its text colour"
hasnt 'href="/index.php/smoke-events/' "event links do not jump to another calendar menu item"

expect 200 "month view" "$BASE/index.php/smoke-events?mode=month"
noerrors "month view"
has "m365integration-month-grid" "month grid rendered"
expect 200 "month view, five months into a six-month event" "$BASE/index.php/smoke-events?mode=month&month=2031-05"
noerrors "month view of a long event"
has "Long term event" "an event that started months earlier is on the grid"
expect 200 "previous month" "$BASE/index.php/smoke-events?month=$PREV_MONTH"
noerrors "previous month"
has "Last month event" "Previous month shows last month's event"
hasnt "This month event" "and not this month's"
has 'm365integration-period-today' "\"This month\" link on another month"
has 'm365integration-filter-clear' "\"Clear filters\" link on another month"
expect 200 "next month" "$BASE/index.php/smoke-events?month=$NEXT_MONTH"
has "Next month event" "Next month shows next month's event"
hasnt "This month event" "and not this month's"
# The month reached is remembered for the visitor (page numbers and filters keep it).
JAR="$WORKDIR/cookies"
expect 200 "previous month, with a session" -c "$JAR" -b "$JAR" "$BASE/index.php/smoke-events?month=$PREV_MONTH"
expect 200 "the page again in that session" -c "$JAR" -b "$JAR" "$BASE/index.php/smoke-events"
has "Last month event" "the month reached is kept"
expect 200 "month view in that session" -c "$JAR" -b "$JAR" "$BASE/index.php/smoke-events?mode=month"
has "month=$(php -r 'echo (new DateTimeImmutable("first day of last month", new DateTimeZone("UTC")))->modify("-1 month")->format("Y-m");')\"" "the month view shows the same month"
expect 200 "filters reset in that session" -c "$JAR" -b "$JAR" "$BASE/index.php/smoke-events?filter_reset=1&mode=list"
has "This month event" "\"Clear filters\" goes back to this month"
expect 200 "search in this month only" "$BASE/index.php/smoke-events?mode=list&filter_search=Holiday"
hasnt "m365integration-card-main" "a search looks in the month shown"
has "month=all" "and offers to search all dates"
expect 200 "search all dates" -c "$JAR" -b "$JAR" "$BASE/index.php/smoke-events?mode=list&filter_search=Holiday"
expect 200 "search all dates" -c "$JAR" -b "$JAR" "$BASE/index.php/smoke-events?mode=list&month=all"
has "Holiday" "\"Search all dates\" finds the event of another year"
expect 200 "Year filter" "$BASE/index.php/smoke-events?filter_year=2030&filter_month=0"
has "Holiday" "Year filter keeps the event of that year"
hasnt "Board meeting; budget" "Year filter leaves out other years"
expect 200 "Month and Year filter" "$BASE/index.php/smoke-events?filter_year=2031&filter_month=1"
has "Long term event" "Month filter keeps the event of that month"
hasnt "Holiday" "Month filter leaves out other months"
expect 200 "Month filter without a match" "$BASE/index.php/smoke-events?filter_year=2031&filter_month=9"
hasnt "m365integration-card-main" "a month without events lists none"
expect 200 "Month and Year sent as arrays or nonsense" -g "$BASE/index.php/smoke-events?filter_year[]=2030&filter_month=13"
noerrors "Month and Year sent as arrays or nonsense"
expect 200 "filters reset" "$BASE/index.php/smoke-events?filter_reset=1"
expect 200 "filters sent as arrays" -g "$BASE/index.php/smoke-events?filter_search[]=x&filter_category[]=a&filter_location[a][b]=c&filter_from[]=2030-01-01&filter_to[]=1&filter_calendar[]=1&filter_time[]=x&filter_type[]=x&list_sort[]=x&mode[]=month&month[]=2031-05"
noerrors "page with array filters"
has "This month event" "array filters count as empty"
expect 200 "search filter" "$BASE/index.php/smoke-events?mode=list&filter_search=budget&$ALL"
has "Board meeting; budget" "filter finds the event"
has 'm365integration-filter-clear' "\"Clear filters\" link shown while a filter is set"
hasnt "Holiday" "filter excludes the others"

expect 200 "public feed" "$BASE/index.php/smoke-events/feed.ics"
grep -qi '^content-type: text/calendar; charset=utf-8' "$WORKDIR/headers" || fail "feed content type"
grep -qi '^x-robots-tag: noindex' "$WORKDIR/headers" || fail "feed robots header"
has "BEGIN:VCALENDAR" "feed is an iCalendar file"
has 'SUMMARY:Board meeting\; budget\, Q4 (moved)' "feed text is escaped per RFC 5545"
hasnt "Staff only" "public feed leaves out non-Public calendars"
php -r '$b = file_get_contents($argv[1]); foreach (explode("\r\n", $b) as $l) { if (strlen($l) > 75) { exit(1); } } exit(str_contains(str_replace("\r\n", "", $b), "\n") ? 1 : 0);' "$WORKDIR/body" || fail "feed lines must be CRLF and at most 75 octets"
ok "feed lines are CRLF and at most 75 octets"
ETAG="$(grep -i '^etag:' "$WORKDIR/headers" | cut -d' ' -f2 | tr -d '\r')"
expect 304 "conditional feed request" -H "If-None-Match: $ETAG" "$BASE/index.php/smoke-events/feed.ics"

expect 404 "personal feed without a token" "$BASE/index.php/smoke-personal/feed.ics"
expect 404 "personal feed with an unknown token" "$BASE/index.php/smoke-personal/feed.ics?token=$(printf 'a%.0s' $(seq 1 64))"
# Pages exist only under a Calendar menu item: no other task may render them without one (and so without its preset filters).
expect 404 "calendar page through the feed controller" "$BASE/index.php?option=com_m365integration&task=feed.display&view=calendar"
hasnt "Board meeting" "no events are listed there"
expect 404 "calendar page through an unknown feed task" "$BASE/index.php?option=com_m365integration&task=feed.anything&view=calendar"
# A "Registered" page: calendar apps send only the token, never a login.
TOKEN="$(cat "$WORKDIR/personal-token.txt")"
expect 200 "page with the personal link's menu item is reachable" "$BASE/index.php/smoke-personal"
STAFF_ID="$(cat "$WORKDIR/staff-menu-id.txt")"
[ -n "$STAFF_ID" ] || fail "menu item smoke-staff not found"
expect 200 "personal feed of a Registered page with a valid token" "$BASE/index.php?option=com_m365integration&task=feed.serve&format=ics&calendar=$STAFF_ID&token=$TOKEN"
has "BEGIN:VCALENDAR" "it is an iCalendar file"
has "Staff only event" "it contains the Registered calendar"
expect 404 "the same feed with a wrong token" "$BASE/index.php?option=com_m365integration&task=feed.serve&format=ics&calendar=$STAFF_ID&token=$(printf 'b%.0s' $(seq 1 64))"
expect 404 "the same feed with the token sent as an array" -g "$BASE/index.php?option=com_m365integration&task=feed.serve&format=ics&calendar=$STAFF_ID&token[]=$TOKEN"
expect 404 "the same feed without a token" "$BASE/index.php?option=com_m365integration&task=feed.serve&format=ics&calendar=$STAFF_ID"
ICS_ID="${EVENT_URL##*/}"
expect 200 "single-event .ics" "$BASE/index.php/smoke-events?task=feed.event&format=ics&id=$ICS_ID"
has "BEGIN:VEVENT" "single event exported"
# An array is read as some other ID: the event with that ID (200) or none (404), never an error.
CODE="$(get -g "$BASE/index.php/smoke-events?task=feed.event&format=ics&id[]=$ICS_ID")"
[ "$CODE" = 200 ] || [ "$CODE" = 404 ] || fail "single-event .ics with the id sent as an array: HTTP $CODE"
ok "single-event .ics with the id sent as an array ($CODE)"
noerrors "single-event .ics with an array id"
expect 303 "creating a personal link needs a CSRF token" -X POST "$BASE/index.php/smoke-personal?task=feed.token"

expect 200 "administrator login page" "$BASE/administrator/index.php?option=com_m365integration"
hasnt "Sync now" "backend is not reachable without logging in"

if [ "$ALLOW_CORE_NOTICES" = 1 ]; then
  if grep -aE "$OWN_FILES|Fatal error|Uncaught" "$WORKDIR/php.log" > "$WORKDIR/php-own.log" 2>/dev/null; then cat "$WORKDIR/php-own.log"; fail "PHP errors from this extension were logged"; fi
  ok "no PHP errors from this extension logged ($(sort -u "$WORKDIR/php.log" 2>/dev/null | grep -c . || true) distinct notices from Joomla itself tolerated)"
else
  if [ -s "$WORKDIR/php.log" ]; then cat "$WORKDIR/php.log"; fail "PHP errors were logged"; fi
  ok "no PHP errors logged"
fi

# --- Scheduler -------------------------------------------------------------
"${CLI[@]}" scheduler:list > "$WORKDIR/scheduler.log" 2>&1 || { cat "$WORKDIR/scheduler.log"; fail "scheduler:list"; }
ok "scheduler CLI runs with the task plugin enabled"

if [ "${KEEP_SITE:-0}" = 1 ]; then
  echo; echo "Site kept in $SITE (admin / Integr4tion!Test-pw). Start it with: php -S 127.0.0.1:$PORT -t $SITE"
  exit 0
fi

# --- Uninstall -------------------------------------------------------------
kill "$SERVER_PID" 2>/dev/null || true; SERVER_PID=""
PKG_ID="$("${CLI[@]}" extension:list 2>/dev/null | grep 'PKG_M365INTEGRATION' | awk '{print $2}')"
[ -n "$PKG_ID" ] || fail "package not listed"
# Answer the confirmation prompt: Joomla 5.0's CLI rejects --no-interaction here.
printf 'yes\n' | "${CLI[@]}" extension:remove "$PKG_ID" > "$WORKDIR/ext-remove.log" 2>&1 || { cat "$WORKDIR/ext-remove.log"; fail "package removal"; }
if "${CLI[@]}" extension:list 2>/dev/null | grep -qi 'm365'; then fail "extensions left after uninstall"; fi
ok "all three extensions removed"
php "$ROOT/tests/Integration/uninstalled.php" "$SITE"

echo
echo "Integration test passed: Joomla $JOOMLA_VERSION, $DB_TYPE."
