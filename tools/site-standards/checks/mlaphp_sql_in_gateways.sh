#!/usr/bin/env bash
# memo: commit
# mlaphp_sql_in_gateways REPO: page scripts hold no SQL (MLAPHP chapter 8).
#
# Done when no tracked PHP file under the web directory runs a query itself:
# no ->prepare(, ->query( or ->exec( call and no mysqli_query(. A page script
# calls a gateway method instead, and the gateway under classes/ holds the SQL.
#
# The web directory is wwwroot/. A site with no wwwroot/ whose page scripts
# are in public/ is read there instead, unless the scanner says the server
# serves some other directory (SITE_SERVER_DIRECTORY not ending in /public).
set -uo pipefail
. "$(dirname "${BASH_SOURCE[0]}")/../lib.sh"
need_repo "${1:-}"

web=wwwroot
if [ ! -d "$REPO/wwwroot" ]; then
  served="${SITE_SERVER_DIRECTORY:-}"
  [ -d "$REPO/public" ] && { [ -z "$served" ] || [[ "$served" == */public ]]; } \
    || not_yet "no wwwroot/ or public/ directory; the public-files step comes first"
  web=public
fi

pattern='->(prepare|query|exec)[[:space:]]*\(|\bmysqli_query[[:space:]]*\('
hits="$(git -C "$REPO" ls-files -z -- "$web/*.php" "$web/**/*.php" 2>/dev/null \
  | (cd "$REPO" && xargs -0 -r grep -EHn -e "$pattern" | grep -Ev "^[^:]*:[0-9]+:[[:space:]]*(//|#|/?\\*)") || true)"
[ -z "$hits" ] || {
  n="$(printf '%s\n' "$hits" | wc -l)"
  files="$(printf '%s\n' "$hits" | cut -d: -f1 | sort -u | wc -l)"
  not_yet "$n query call(s) in $files page script(s), first $(printf '%s\n' "$hits" | head -1 | cut -d: -f1,2)"
}
pass "no page script runs a query itself"
