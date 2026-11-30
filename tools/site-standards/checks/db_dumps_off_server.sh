#!/usr/bin/env bash
# db_dumps_off_server REPO: a copy of the site's database dumps is kept
# where the site's own user cannot reach it.
#
# The step is an idea: how the copies are made is not designed yet, so there
# is nothing to look for and this always answers "could not tell".
set -uo pipefail
HERE="$(dirname "${BASH_SOURCE[0]}")"
. "$HERE/../lib.sh"
need_repo "${1:-}"
unknown "this step is an idea: nothing makes off-server copies yet, so nothing checks for them"
