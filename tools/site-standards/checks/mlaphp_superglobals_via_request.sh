#!/usr/bin/env bash
# memo: commit
# mlaphp_superglobals_via_request REPO: superglobals are read through
# \Mlaphp\Request (MLAPHP chapter 5).
#
# Done when no tracked PHP file outside vendor/, Tests/ and the Request class
# itself names $_GET, $_POST, $_COOKIE, $_SERVER, $_FILES, $_ENV, $_REQUEST or
# $_SESSION, or calls filter_input() or filter_input_array(), which read the
# same request by another door. Reading the request body (php://input) is not
# counted: the Request object does not carry it.
set -uo pipefail
. "$(dirname "${BASH_SOURCE[0]}")/../lib.sh"
need_repo "${1:-}"

pattern='\$_(GET|POST|COOKIE|SERVER|FILES|ENV|REQUEST|SESSION)\b|\bfilter_input(_array)?[[:space:]]*\('
hits="$(git -C "$REPO" ls-files -z -- '*.php' ':!:vendor/**' ':!:Tests/**' \
    ':!:classes/Mlaphp/Request.php' 2>/dev/null \
  | (cd "$REPO" && xargs -0 -r grep -EHn "$pattern" | grep -Ev "^[^:]*:[0-9]+:[[:space:]]*(//|#|/?\\*)") || true)"
[ -z "$hits" ] || {
  n="$(printf '%s\n' "$hits" | wc -l)"
  not_yet "$n superglobal read(s) outside \\Mlaphp\\Request, first $(printf '%s\n' "$hits" | head -1 | cut -d: -f1,2)"
}
pass "superglobals are read through \\Mlaphp\\Request"
