#!/usr/bin/env bash
# Ask an FS server for its facts, from Lemur 13, and print them as one JSON
# object. The server's <alias>_facts host has a forced-command key whose
# command, fs-deets.sh, prints one "name: value" line per fact and takes no
# arguments; an empty value means the server could not tell. This turns the
# lines into JSON here, where python3 does the quoting, and adds ssh_alias,
# which the server does not know.
#
#   tools/ec2-sweep/sweep_fs.sh <alias>
#
# Unlike sweep.sh it sends no hostname=directory pairs and never falls back
# to the full <alias>: the facts key is the only way in. Nothing imports the
# JSON yet. Exits 1 if the server gives no answer with answered_at_utc.
#
# Override for testing: SWEEP_SSH (default ssh -o BatchMode=yes
# -o ConnectTimeout=15).
set -euo pipefail

[ $# -eq 1 ] && [ -n "$1" ] && [ "${1:0:1}" != "-" ] \
  || { echo "Usage: sweep_fs.sh <alias>" >&2; exit 2; }
alias_="$1"
read -r -a ssh_cmd <<< "${SWEEP_SSH:-ssh -o BatchMode=yes -o ConnectTimeout=15}"

# The facts host's stderr is noisy (PTY and shared-connection lines); only
# stdout counts.
answer="$("${ssh_cmd[@]}" -T "${alias_}_facts" </dev/null 2>/dev/null | tr -d '\r' || true)"

python3 -I -B -c '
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
' "$alias_" <<< "$answer"
