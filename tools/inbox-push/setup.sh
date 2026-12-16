#!/usr/bin/env bash
# Switch inbox pushes on or off for an agent, from Lemur 13.
#
#   tools/inbox-push/setup.sh <name> <aiu_id>               on; write its topic file
#   tools/inbox-push/setup.sh --new-topic <name> <aiu_id>   the old topic leaked
#   tools/inbox-push/setup.sh --off <name> <aiu_id>         off; remove its topic file
#
# The topic goes straight into ~/.config/jikan-push/<name>.topic (mode 600),
# which listen.py reads. It is a secret and is never shown.
set -euo pipefail

usage() { echo "usage: setup.sh [--new-topic|--off] <name> <aiu_id>" >&2; exit 2; }

verb=on
case "${1:-}" in
  --new-topic) verb=new-topic; shift ;;
  --off) verb=off; shift ;;
esac
[ $# -eq 2 ] && [[ "$1" =~ ^[A-Za-z0-9_-]+$ ]] && [[ "$2" =~ ^[1-9][0-9]*$ ]] || usage
dir="$HOME/.config/jikan-push"
file="$dir/$1.topic"

answer=$(ssh mg "/usr/local/php85/bin/php ~/mg.robnugen.com/tools/inbox_push.php $verb $2")
if [ "$verb" = off ]; then
  rm -f -- "$file"
  echo "$answer"
  exit 0
fi
[[ "$answer" =~ ^[0-9a-f]{40}$ ]] || { echo "setup.sh: the server's answer is not a topic; nothing written" >&2; exit 1; }
umask 077
mkdir -p "$dir"
printf '%s\n' "$answer" > "$file.new"
mv -- "$file.new" "$file"
echo "Push is on for actor $2. Listen with: $(dirname "$(realpath "$0")")/listen.py $1"
