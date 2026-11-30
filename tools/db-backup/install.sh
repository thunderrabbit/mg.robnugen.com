#!/usr/bin/env bash
# Put the daily database backup on a site's server, from Lemur 13. Run it
# from anywhere inside the site's checkout. It is never copied to a server.
#
#   tools/db-backup/install.sh                      install, or update, and dump once
#   tools/db-backup/install.sh --keep=14            keep 14 dumps (1 to 99)
#   tools/db-backup/install.sh --dry-run            say what it would do; change nothing
#   tools/db-backup/install.sh --shortcode=example  when a checkout holds several sites
#
# mg says which server the site is on (`site.sh next-step`, as db-open.sh
# asks). On that server it leaves, for the site whose checkout is <site>:
#
#   ~/db-backups/<site>/backup-NN-<site>.sh    backup.sh, named for what it does
#   one line in the user's crontab             a daily run of that script
#
# NN is the number of dumps kept: --keep, else what the site already has,
# else 7. Running it again updates the script. A different --keep renames
# the script and rewrites the site's cron line, so a site always has one
# script and one line. No other line of the crontab is touched.
#
# It then runs the script once, so the first dump exists at once. The dump
# stays on the server; nothing of it comes back here.
set -euo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

stop () {
    echo "$1" >&2
    exit 1
}

DRY_RUN=no
KEEP=""
SHORTCODE=""
for arg in "$@"; do
    case "$arg" in
        --dry-run) DRY_RUN=yes ;;
        --keep=*) KEEP="${arg#--keep=}" ;;
        --shortcode=*) SHORTCODE="${arg#--shortcode=}" ;;
        *) stop "Usage: install.sh [--dry-run] [--keep=<1 to 99>] [--shortcode=<code>]" ;;
    esac
done
if [ -n "$KEEP" ]; then
    [[ "$KEEP" =~ ^[1-9][0-9]?$ ]] || stop "--keep takes a number from 1 to 99."
fi

# Which site is this? The checkout's path under ~/work is what mg knows it by.
TOP=$(git rev-parse --show-toplevel 2> /dev/null) || stop "This is not inside a git checkout."
WORK_ROOT="${WORK_ROOT:-$HOME/work}"
case "$TOP" in
    "$WORK_ROOT"/*) ;;
    *) stop "This checkout is not under $WORK_ROOT." ;;
esac
ASKED="--checkout=${TOP#"$WORK_ROOT"/}"
[ -z "$SHORTCODE" ] || ASKED="--shortcode=$SHORTCODE"

echo "Asking mg where this site is..." >&2
SITE_CMD="${SCAN_SITE_CMD:-$HERE/../site-standards/site.sh}"
REPLY=$($SITE_CMD next-step "$ASKED") || stop "mg did not answer for this checkout."

# One line per fact, or one line starting with "stop:" and a sentence.
mapfile -t FACTS < <(printf '%s' "$REPLY" | python3 -I -c '
import json, re, sys
try:
    reply = json.load(sys.stdin)
except ValueError:
    sys.exit("stop:mg answered with something that is not JSON.")
codes = reply.get("shortcodes") or []
if len(codes) > 1:
    sys.exit("stop:This checkout holds several sites. Add --shortcode= with one of: " + ", ".join(codes))
facts = reply.get("facts") or {}
server = facts.get("server") or {}
if reply.get("site") is None or not facts.get("shortcode"):
    sys.exit("stop:This checkout is not a site on the standards page.")
if not server.get("ssh_alias") or not server.get("directory"):
    sys.exit("stop:mg has no server for this site: " + str(facts.get("server_problem") or "no server link"))
if server["directory"].startswith("/"):
    sys.exit("stop:This site is not on DreamHost, and this backs up DreamHost databases only.")
if not re.fullmatch(r"[A-Za-z0-9][A-Za-z0-9._-]*", server["ssh_alias"]):
    sys.exit("stop:The ssh alias mg gave is not one this will use.")
if not re.fullmatch(r"[A-Za-z0-9_][A-Za-z0-9._-]*(/[A-Za-z0-9._-]+)*", server["directory"]) \
        or ".." in server["directory"].split("/"):
    sys.exit("stop:The server directory mg gave is not one this will use.")
print(facts["shortcode"])
print(server["ssh_alias"])
print(server["directory"])
print(facts.get("php_current") or "")
' 2>&1)

case "${FACTS[0]:-}" in
    stop:*) stop "${FACTS[0]#stop:}" ;;
    "") stop "mg's answer could not be read." ;;
esac
SITE="${FACTS[0]}"
ALIAS="${FACTS[1]}"
DIRECTORY="${FACTS[2]}"
PHP_CURRENT="${FACTS[3]:-}"

# The served PHP where a sweep has seen which it is: the shell's own `php`
# on DreamHost is older and may not parse the site's config class.
REMOTE_PHP="php"
if [[ "$PHP_CURRENT" =~ ^([0-9]+)\.([0-9]+) ]]; then
    REMOTE_PHP="/usr/local/php${BASH_REMATCH[1]}${BASH_REMATCH[2]}/bin/php"
fi

# A time of night worked out from the shortcode, so the sites on one server
# do not all dump in the same minute: 01:00 to 04:59, by the server's clock.
NUMBER=$(printf '%s' "$SITE" | cksum | cut -d' ' -f1)
MINUTE=$((NUMBER % 60))
HOUR=$((1 + NUMBER / 60 % 4))

SCRIPT64=$(base64 -w0 "$HERE/backup.sh")

echo "Asking the site's server..." >&2
ssh "$ALIAS" "bash -s -- $(printf '%q ' "$DRY_RUN" "$DIRECTORY" "${KEEP:--}" "$MINUTE" "$HOUR" "$REMOTE_PHP" "$SITE" "$SCRIPT64")" << 'REMOTE' || stop "$SITE: the backup is not in place."
set -euo pipefail
umask 077
dry_run=$1 directory=$2 keep=$3 minute=$4 hour=$5 php=$6 shortcode=$7 script64=$8

say () { echo "$shortcode: $1"; }

root=$(git -c 'safe.directory=*' -C "$directory" rev-parse --show-toplevel 2> /dev/null) \
    || { say "no git checkout at $directory on the server."; exit 1; }
site=$(basename "$root")
[[ "$site" =~ ^[A-Za-z0-9][A-Za-z0-9._-]*$ ]] || { say "the checkout's name is not one this will use."; exit 1; }
home="$HOME/db-backups/$site"

# What the site has now: its script, and so the number it keeps.
has=""
for found in "$home"/backup-[0-9][0-9]-"$site".sh; do
    if [ -e "$found" ]; then has="$found"; fi
done
if [ "$keep" = "-" ]; then
    keep=7
    if [ -n "$has" ]; then
        number=$(basename "$has")
        number=${number#backup-}
        keep=$((10#${number%%-*}))
    fi
fi
name=$(printf 'backup-%02d-%s.sh' "$keep" "$site")
line=$(printf '%d %d * * * %s %s %s > /dev/null 2>&1' "$minute" "$hour" "$home/$name" "$directory" "$php")
at=$(printf '%02d:%02d' "$hour" "$minute")

# The crontab as it is. "no crontab for <user>" is an empty one; any other
# failure stops here, because writing back a list that was not read would
# delete every other line.
if ! crontab=$(crontab -l 2> "${TMPDIR:-/tmp}/db-backup-crontab.$$"); then
    said=$(cat "${TMPDIR:-/tmp}/db-backup-crontab.$$")
    rm -f "${TMPDIR:-/tmp}/db-backup-crontab.$$"
    case "$said" in
        *"no crontab for"*) crontab="" ;;
        *) say "the user's crontab could not be read, so nothing was changed."; exit 1 ;;
    esac
fi
rm -f "${TMPDIR:-/tmp}/db-backup-crontab.$$"

if [ "$dry_run" = yes ]; then
    if [ -n "$has" ]; then
        say "would update ~/db-backups/$site/$name (now $(basename "$has")), keeping $keep dumps, daily at $at by the server's clock."
    else
        say "would install ~/db-backups/$site/$name, keeping $keep dumps, daily at $at by the server's clock."
    fi
    exit 0
fi

mkdir -p "$home"
chmod 700 "$HOME/db-backups" "$home"
printf '%s' "$script64" | base64 -d > "$home/$name.new"
chmod 700 "$home/$name.new"
for old in "$home"/backup-[0-9][0-9]-"$site".sh; do
    if [ -e "$old" ] && [ "$old" != "$home/$name" ]; then rm -f "$old"; fi
done
mv "$home/$name.new" "$home/$name"

# One line for this site: drop any it had, add today's.
if ! printf '%s\n' "$crontab" | grep -qxF "$line"; then
    {
        printf '%s\n' "$crontab" | grep -vF "/db-backups/$site/backup-" | sed '/./,$!d' || true
        printf '%s\n' "$line"
    } | crontab -
fi
say "~/db-backups/$site/$name is in place, keeping $keep dumps, daily at $at by the server's clock."

if "$home/$name" "$directory" "$php" > /dev/null 2>&1; then
    say "the first run made a dump."
else
    say "the first run made no dump it could keep pruning after: see last-problem or pruning-held in ~/db-backups/$site/ on the server."
    exit 1
fi
REMOTE
