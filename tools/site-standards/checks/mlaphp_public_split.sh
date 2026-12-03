#!/usr/bin/env bash
# memo: commit
# mlaphp_public_split REPO: public files are separate from the rest (MLAPHP
# chapter 13).
#
# Done when the web directory exists and nothing tracked in it is meant to
# stay off the web: classes, templates, SQL, Config.php, .env, composer files,
# vendor/.
#
# The web directory is wwwroot/. A site with no wwwroot/ whose public files
# are in public/ is read there instead, unless the scanner says the server
# serves some other directory (SITE_SERVER_DIRECTORY not ending in /public).
set -uo pipefail
. "$(dirname "${BASH_SOURCE[0]}")/../lib.sh"
need_repo "${1:-}"

web=wwwroot
if [ ! -d "$REPO/wwwroot" ]; then
  served="${SITE_SERVER_DIRECTORY:-}"
  [ -d "$REPO/public" ] && { [ -z "$served" ] || [[ "$served" == */public ]]; } \
    || not_yet "no wwwroot/ or public/: the public files are not separated from the rest"
  web=public
fi

private="$(git -C "$REPO" ls-files -- "$web" 2>/dev/null | grep -E \
  '(^|/)(classes|vendor|templates)/|\.tpl\.php$|\.sql$|(^|/)Config\.php$|(^|/)\.env|(^|/)composer\.(json|lock)$' || true)"
[ -z "$private" ] || {
  n="$(printf '%s\n' "$private" | wc -l)"
  not_yet "$n non-public file(s) inside $web/, first $(printf '%s\n' "$private" | head -1)"
}
pass "$web/ holds only what the web needs"
