#!/usr/bin/env bash
# Dump one site's database, and keep the newest few dumps. Runs on the
# site's own server, daily, from the site user's cron.
#
# This file is the source. install.sh copies it to a server as
#
#   ~/db-backups/<site>/backup-NN-<site>.sh
#
# where <site> is the name of the site's checkout (its domain, on
# DreamHost) and NN is how many dumps it keeps. The script reads both from
# its own name, so the name always says what it does.
#
#   backup-NN-<site>.sh DIRECTORY [PHP]
#
# DIRECTORY is the site's web directory, relative to the user's home or
# absolute. PHP is the php to read the site's config with (default: php).
#
# The four database values come from the site's site_config.php, or from
# its old config class where the site has not converted: the places and the
# order db-open.sh uses. The password reaches mysqldump through a mode-600
# file that is removed again, never on a command line, and nothing here
# prints a value.
#
# A dump is written as <site>-<UTC time>.sql.gz.partial and renamed to
# .sql.gz only when mysqldump succeeded and the dump holds its last line.
# Older dumps are deleted only after such a dump, and never when the new one
# is under half the size of the one before: an emptied database must not
# push out the last good dumps. Then the file pruning-held is left, nothing
# is deleted on any later run either, and a person looks and removes it.
#
# Files beside the dumps, all for a person to read on the server:
#   last-problem    one line on why the last run made no dump; gone after a good run
#   last-error.log  what mysqldump said on that run
#   pruning-held    one line on why nothing is being deleted
set -uo pipefail
umask 077

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ME="$(basename "${BASH_SOURCE[0]}")"

if [[ ! "$ME" =~ ^backup-([0-9]{2})-([A-Za-z0-9][A-Za-z0-9._-]*)\.sh$ ]]; then
    echo "This runs under the name backup-NN-<site>.sh, which install.sh gives it." >&2
    exit 2
fi
KEEP=$((10#${BASH_REMATCH[1]}))
SITE="${BASH_REMATCH[2]}"
if [ "$KEEP" -lt 1 ] || [ "$(basename "$HERE")" != "$SITE" ]; then
    echo "$ME belongs in a directory named $SITE, and keeps at least 1 dump." >&2
    exit 2
fi
DIRECTORY="${1:-}"
PHP="${2:-php}"
if [ -z "$DIRECTORY" ]; then
    echo "Usage: $ME DIRECTORY [PHP]" >&2
    exit 2
fi

# The run made no dump: say why, where the check and a person will see it.
problem () {
    printf '%s %s\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$1" > "$HERE/last-problem"
    echo "$SITE: $1" >&2
    exit 1
}

cd "$HOME" || problem "the user's home could not be entered"
rm -f "$HERE"/*.sql.gz.partial "$HERE"/.my-*.cnf

# PHP reads the config, so the quoting in it is PHP's to understand. Each
# value comes back base64 on a line of its own.
ANSWER_TEXT=$("$PHP" -- "$DIRECTORY" 2> /dev/null << 'PHP'
<?php
$places = [
    ['site_config.php', null],
    ['classes/Config/Config.php', 'Config\Config'],
    ['classes/Config.php', 'Config'],
];
$found = null;
$root = $argv[1];
for ($up = 0; $up < 3 && $found === null; $up++, $root = dirname($root)) {
    foreach ($places as [$file, $class]) {
        if (is_file("$root/$file")) {
            $found = [$file, $class, $root];
            break;
        }
    }
}
if ($found === null) {
    exit(1);
}
[$file, $class, $root] = $found;
try {
    $config = require "$root/$file";
    if ($class !== null) {
        $config = get_object_vars(new $class());
    }
} catch (\Throwable $e) {
    exit(1);
}
foreach (['dbHost', 'dbUser', 'dbPass', 'dbName'] as $key) {
    echo base64_encode(is_array($config) && is_scalar($config[$key] ?? null) ? (string) $config[$key] : ''), "\n";
}
PHP
) || problem "the site's database settings could not be read"
mapfile -t ANSWER <<< "$ANSWER_TEXT"
unset ANSWER_TEXT

DB_HOST=$(printf '%s' "${ANSWER[0]:-}" | base64 -d)
DB_USER=$(printf '%s' "${ANSWER[1]:-}" | base64 -d)
DB_PASS=$(printf '%s' "${ANSWER[2]:-}" | base64 -d)
DB_NAME=$(printf '%s' "${ANSWER[3]:-}" | base64 -d)
unset ANSWER
if [ -z "$DB_HOST" ] || [ -z "$DB_USER" ] || [ -z "$DB_PASS" ] || [ -z "$DB_NAME" ]; then
    problem "the site's config is missing one of dbHost, dbUser, dbPass and dbName"
fi

SECRETS=$(mktemp "$HERE/.my-XXXXXX.cnf") || problem "no file could be made for mysqldump's settings"
trap 'rm -f "$SECRETS"' EXIT
# The file format takes a backslash as an escape, so double any in a value.
ESCAPED_PASS=${DB_PASS//\\/\\\\}
printf '[client]\nhost="%s"\nuser="%s"\npassword="%s"\n' \
    "$DB_HOST" "$DB_USER" "${ESCAPED_PASS//\"/\\\"}" > "$SECRETS"
unset DB_PASS ESCAPED_PASS

STAMP="${DB_BACKUP_STAMP:-$(date -u +%Y%m%d-%H%M%S)}"
DUMP="$HERE/$SITE-$STAMP.sql.gz"

# The newest finished dump before this one, to compare sizes with.
BEFORE=""
for existing in "$HERE/$SITE"-*.sql.gz; do
    if [ -e "$existing" ]; then BEFORE="$existing"; fi
done

# --no-tablespaces: a shared-hosting user may not read them, and they are
# not needed to restore. --single-transaction: no table is locked.
# --defaults-file, not --defaults-extra-file: the user's own ~/.my.cnf is
# then not read. One with a database= line suits mysql and stops mysqldump.
mysqldump --defaults-file="$SECRETS" --single-transaction --no-tablespaces \
    --routines --triggers "$DB_NAME" 2> "$HERE/last-error.log" | gzip > "$DUMP.partial"
STATUS=("${PIPESTATUS[@]}")
if [ "${STATUS[0]}" -ne 0 ] || [ "${STATUS[1]}" -ne 0 ]; then
    rm -f "$DUMP.partial"
    problem "mysqldump failed (see last-error.log beside the dumps)"
fi
if ! gzip -dc "$DUMP.partial" | tail -n 1 | grep -q '^-- Dump completed'; then
    rm -f "$DUMP.partial"
    problem "the dump was cut short: it does not end with mysqldump's last line"
fi
mv "$DUMP.partial" "$DUMP"
rm -f "$HERE/last-problem" "$HERE/last-error.log"

if [ -n "$BEFORE" ] && [ ! -e "$HERE/pruning-held" ]; then
    NEW_SIZE=$(stat -c %s "$DUMP")
    OLD_SIZE=$(stat -c %s "$BEFORE")
    if [ $((NEW_SIZE * 2)) -lt "$OLD_SIZE" ]; then
        printf '%s %s is under half the size of %s. Nothing is deleted until a person has looked and removed this file.\n' \
            "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$(basename "$DUMP")" "$(basename "$BEFORE")" > "$HERE/pruning-held"
    fi
fi

if [ -e "$HERE/pruning-held" ]; then
    echo "$SITE: dumped, and deleted nothing: pruning is held (see pruning-held beside the dumps)." >&2
    exit 1
fi

DUMPS=("$HERE/$SITE"-*.sql.gz)
EXTRA=$((${#DUMPS[@]} - KEEP))
if [ "$EXTRA" -gt 0 ]; then
    rm -f "${DUMPS[@]:0:$EXTRA}"
fi
echo "$SITE: dumped; the newest $KEEP are kept."
