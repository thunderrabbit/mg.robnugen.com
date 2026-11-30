#!/usr/bin/env bash
# db_dumped_daily REPO: the site's server dumps its database every day and
# keeps the newest few (tools/db-backup in mg's checkout).
#
# Asks the server (SITE_SERVER_SSH_ALIAS, SITE_SERVER_DIRECTORY) through
# server_facts.py, which counts and dates the dumps and hashes the backup
# script. No dump is opened. The checkout is not read. DreamHost servers only;
# any other gets "could not tell".
set -uo pipefail
HERE="$(dirname "${BASH_SOURCE[0]}")"
. "$HERE/../lib.sh"
need_repo "${1:-}"

SOURCE="$HERE/../../db-backup/backup.sh"
# A dump is due every 24 hours; two hours' grace for a slow night.
MAX_AGE_HOURS=26

alias_="${SITE_SERVER_SSH_ALIAS:-}"
[[ "$alias_" =~ ^[A-Za-z0-9][A-Za-z0-9._-]*$ ]] || unknown "no ssh login for the server to ask about its database dumps"
need_server_dir "${SITE_SERVER_DIRECTORY:-}" "the server's"
[[ "$SERVER_DIR" != /* ]] || unknown "only a DreamHost server is asked about its database dumps"
[ -f "$SOURCE" ] || unknown "no tools/db-backup/backup.sh beside these checks to compare with"

answer="$(python3 -I -B "$HERE/../server_facts.py" backups "$alias_" "$SERVER_DIR" 2>&1 </dev/null)" \
  || unknown "${answer:-the server did not answer}"
fact() { sed -n "s/^$1: //p" <<< "$answer"; }

scripts="$(fact scripts)"
name="$(fact name)"
[ "$scripts" != 0 ] || not_yet "no backup script on the server: run tools/db-backup/install.sh from the site's checkout"
[ "$scripts" = 1 ] || not_yet "the site's backup directory holds $scripts backup scripts; it should hold one"
[[ "$name" =~ ^backup-([0-9]{2})- ]] || unknown "the server's backup script has a name this check does not know"
keep=$((10#${BASH_REMATCH[1]}))

wanted="$(sha256sum < "$SOURCE" | cut -c1-64)"
[ "$(fact sha256)" = "$wanted" ] || not_yet "the server's backup script is not the current one: run tools/db-backup/install.sh again"

count="$(fact count)"
[ "$count" != 0 ] || not_yet "the backup script is in place and has made no dump yet"
[ "$(fact held)" = no ] || not_yet "a dump came out under half the size of the one before, so nothing is being deleted: a person must look"
[ "$(fact problem)" = no ] || not_yet "the last run made no dump (last-problem beside the dumps says why)"

hours=$(( ($(fact now) - $(fact newest)) / 3600 ))
[ "$hours" -lt "$MAX_AGE_HOURS" ] || not_yet "the newest dump is $hours hours old"
[ "$count" -le "$keep" ] || not_yet "$count dumps are kept where $keep should be"
pass "dumped $hours hours ago; $count kept of $keep"
