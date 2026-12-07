#!/usr/bin/env bash
# Sweep the EC2 servers mg knows, from Lemur 13: ask mg for the servers and
# their hostnames, run the pinned deets.sh on each server over ssh, and stream
# each answer to tools/import_ec2_sweep.php on mg. Nothing schedules this yet;
# Rob runs it, as he runs the DreamHost sweep.
#
#   tools/ec2-sweep/sweep.sh [--dry-run] [alias ...]
#
# A server that does not answer is reported and skipped; the others still
# import. Exits 1 if any server failed. --dry-run imports inside a transaction
# that is rolled back, so the summary shows what a real run would do.
#
# Facts host: if the machine has an ssh host named <alias>_facts (a
# forced-command key whose command is the pinned deets.sh), sweep.sh asks it
# first, sending the hostname=directory pairs as the command line, which
# the forced command sees as SSH_ORIGINAL_COMMAND. That host's stderr is noisy
# (PTY and shared-connection lines), so only a stdout line that starts with
# "{" counts. Without that host, or if it gives no document, the full <alias>
# runs the installed copy of deets.sh as before.
#
# FS servers are skipped: a server serving any site of the fs standard (from
# site.sh sites) answers only tools/ec2-sweep/sweep_fs.sh, through a facts
# key that takes no pairs.
#
# Overrides for testing: SWEEP_SSH (default ssh -o BatchMode=yes
# -o ConnectTimeout=15), SWEEP_SITE_CMD (default site.sh beside the scanner),
# SWEEP_IMPORT_CMD (default the importer over ssh mg).
set -euo pipefail

here="$(cd "$(dirname "$0")" && pwd)"
dry_run=""
only=()
for arg in "$@"; do
  case "$arg" in
    --dry-run) dry_run="--dry-run" ;;
    -*) echo "Unknown option: $arg. Usage: sweep.sh [--dry-run] [alias ...]" >&2; exit 2 ;;
    *) only+=("$arg") ;;
  esac
done

site_cmd="${SWEEP_SITE_CMD:-$here/../site-standards/site.sh}"
import_cmd="${SWEEP_IMPORT_CMD:-ssh mg '/usr/local/php85/bin/php ~/mg.robnugen.com/tools/import_ec2_sweep.php'}"
[ -z "$dry_run" ] || import_cmd+=" --dry-run"
read -r -a ssh_cmd <<< "${SWEEP_SSH:-ssh -o BatchMode=yes -o ConnectTimeout=15}"

servers="$($site_cmd ec2-servers)" || { echo "Could not get the server list from mg." >&2; exit 1; }
# Without the sites, an FS server cannot be told apart, so stop rather than
# send it pairs.
sites="$($site_cmd sites)" || { echo "Could not get the site list from mg." >&2; exit 1; }
fs_aliases="$(python3 -I -B -c '
import json, sys
for s in json.load(sys.stdin):
    if s.get("standard") == "fs" and (s.get("server") or {}).get("ssh_alias"):
        print(s["server"]["ssh_alias"])
' <<< "$sites")"
# One line per server: alias, then hostname=directory pairs, tab-separated.
lines="$(python3 -I -B -c '
import json, sys
for s in json.load(sys.stdin):
    print("\t".join([s["ssh_alias"], *(d["domain"] + "=" + d["directory"] for d in s["domains"])]))
' <<< "$servers")"

failed=0
seen=0
while IFS=$'\t' read -r alias_ pairs_tsv; do
  [ -n "$alias_" ] || continue
  if [ ${#only[@]} -gt 0 ]; then
    printf '%s\n' "${only[@]}" | grep -qxF -- "$alias_" || continue
  fi
  seen=$((seen + 1))
  if [ -n "$fs_aliases" ] && grep -qxF -- "$alias_" <<< "$fs_aliases"; then
    echo "$alias_: an FS server; skipped (use tools/ec2-sweep/sweep_fs.sh $alias_)" >&2; continue
  fi
  IFS=$'\t' read -r -a pairs <<< "$pairs_tsv"
  if [ ${#pairs[@]} -eq 0 ]; then
    echo "$alias_: no hostnames entered; nothing to sweep" >&2; continue
  fi
  echo "Sweeping $alias_ (${#pairs[@]} hostname(s))..." >&2
  answer="$( ("${ssh_cmd[@]}" -T "${alias_}_facts" "${pairs[*]}" 2>/dev/null </dev/null || true) \
             | grep -m1 -E '^\{' | tr -d '\r' || true)"
  if [ -z "$answer" ]; then
    if ! answer="$("${ssh_cmd[@]}" "$alias_" '~/.local/bin/sweep_ec2_deets_for_mg.sh' "${pairs[@]}")"; then
      echo "$alias_: the server did not answer; is there an ${alias_}_facts host, or is deets.sh installed (tools/ec2-sweep/install.sh $alias_)?" >&2
      failed=1; continue
    fi
  fi
  # The server does not know its own alias on this machine; mg needs it. The
  # reflog is for the scanner's soak check, not for mg's tables.
  if ! document="$(python3 -I -B -c '
import json, sys
d = json.load(sys.stdin)
if not isinstance(d, dict): raise SystemExit("not an object")
d["ssh_alias"] = sys.argv[1]
for dom in d.get("domains", []): dom.pop("reflog", None)
print(json.dumps(d))
' "$alias_" <<< "$answer" 2>/dev/null)"; then
    echo "$alias_: the server's answer was not a sweep document; is deets.sh installed there cleanly (tools/ec2-sweep/install.sh $alias_)?" >&2
    failed=1; continue
  fi
  if ! bash -c "$import_cmd" <<< "$document"; then
    failed=1
  fi
done <<< "$lines"

if [ ${#only[@]} -gt 0 ] && [ "$seen" -lt ${#only[@]} ]; then
  echo "Not every alias named is a server mg knows; see site.sh ec2-servers." >&2; failed=1
fi
exit $failed
