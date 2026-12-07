#!/usr/bin/env bash
# Ask an FS server for its facts, from Lemur 13, and stream them as one JSON
# object to tools/import_fs_sweep.php on mg. The server's <alias>_facts host
# has a forced-command key whose command, fs-deets.sh, prints one "name: value" line per fact and takes no
# arguments; an empty value means the server could not tell. This turns the
# lines into JSON here, where python3 does the quoting, and adds ssh_alias,
# which the server does not know.
#
#   tools/ec2-sweep/sweep_fs.sh [--dry-run | --print] <alias>
#
# --dry-run imports inside a transaction that is rolled back; --print only
# prints the JSON. Unlike sweep.sh it sends no hostname=directory pairs and
# never falls back to the full <alias>: the facts key is the only way in.
# Exits 1 if the server gives no answer with answered_at_utc, or the import
# is refused.
#
# Overrides for testing: SWEEP_SSH (default ssh -o BatchMode=yes
# -o ConnectTimeout=15), SWEEP_IMPORT_CMD (default the importer over ssh mg).
set -euo pipefail

usage="Usage: sweep_fs.sh [--dry-run | --print] <alias>"
mode=import
alias_=""
for arg in "$@"; do
  case "$arg" in
    --dry-run) mode=dry-run ;;
    --print) mode=print ;;
    -*) echo "Unknown option: $arg. $usage" >&2; exit 2 ;;
    *) [ -z "$alias_" ] || { echo "$usage" >&2; exit 2; }; alias_="$arg" ;;
  esac
done
[ -n "$alias_" ] || { echo "$usage" >&2; exit 2; }

import_cmd="${SWEEP_IMPORT_CMD:-ssh mg '/usr/local/php85/bin/php ~/mg.robnugen.com/tools/import_fs_sweep.php'}"
[ "$mode" != dry-run ] || import_cmd+=" --dry-run"
read -r -a ssh_cmd <<< "${SWEEP_SSH:-ssh -o BatchMode=yes -o ConnectTimeout=15}"

# The facts host's stderr is noisy (PTY and shared-connection lines); only
# stdout counts.
answer="$("${ssh_cmd[@]}" -T "${alias_}_facts" </dev/null 2>/dev/null | tr -d '\r' || true)"

document="$(python3 -I -B -c '
import json, re, sys
facts = {}
for line in sys.stdin.read().splitlines():
    m = re.fullmatch(r"([a-z0-9_]+): ?(.*)", line)
    if m:
        facts[m.group(1)] = m.group(2)
if not facts.get("answered_at_utc"):
    raise SystemExit(sys.argv[1] + ": no facts came back from " + sys.argv[1] + "_facts")
facts["ssh_alias"] = sys.argv[1]
print(json.dumps(facts))
' "$alias_" <<< "$answer")"

if [ "$mode" = print ]; then
  printf '%s\n' "$document"
else
  bash -c "$import_cmd" <<< "$document"
fi
