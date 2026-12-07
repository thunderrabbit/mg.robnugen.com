#!/usr/bin/env bash
# memo: commit
# mlaphp_superglobals_via_request REPO: superglobals are read through
# \Mlaphp\Request (MLAPHP chapter 5).
#
# Done when no tracked PHP file outside vendor/, Tests/ and the Request class
# itself names $_GET, $_POST, $_COOKIE, $_SERVER, $_FILES, $_ENV, $_REQUEST or
# $_SESSION, or calls filter_input() or filter_input_array(), which read the
# same request by another door.
#
# Not counted: a read above a script's own include of prepend.php. Such a
# line answers before anything is loaded (a CORS preflight, a refused
# method), when no Request object exists yet. Reading the request body
# (php://input) is not counted either: the Request object does not carry it.
set -uo pipefail
. "$(dirname "${BASH_SOURCE[0]}")/../lib.sh"
need_repo "${1:-}"

# One pass per file. Reads are held until the file's prepend.php include is
# met, which drops them; a file with no such include gets them all counted.
# shellcheck disable=SC2016
counter='
function flush(   i) { if (!seen) for (i = 1; i <= held_n; i++) print held[i]; held_n = 0; seen = 0 }
FNR == 1 { flush() }
/^[[:space:]]*(include|require)(_once)?[[:space:](].*prepend\.php/ { seen = 1; held_n = 0; next }
/^[[:space:]]*(\/\/|#|\/?\*)/ { next }
/\$_(GET|POST|COOKIE|SERVER|FILES|ENV|REQUEST|SESSION)([^A-Za-z0-9_]|$)|(^|[^A-Za-z0-9_>:$])filter_input(_array)?[[:space:]]*\(/ {
  if (seen) print FILENAME ":" FNR; else held[++held_n] = FILENAME ":" FNR
}
END { flush() }
'
hits="$(git -C "$REPO" ls-files -z -- '*.php' ':!:vendor/**' ':!:Tests/**' \
    ':!:classes/Mlaphp/Request.php' 2>/dev/null \
  | (cd "$REPO" && xargs -0 -r awk "$counter") || true)"
[ -z "$hits" ] || {
  n="$(printf '%s\n' "$hits" | wc -l)"
  not_yet "$n superglobal read(s) outside \\Mlaphp\\Request, first $(printf '%s\n' "$hits" | head -1)"
}
pass "superglobals are read through \\Mlaphp\\Request"
