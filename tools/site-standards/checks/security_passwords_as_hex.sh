#!/usr/bin/env bash
# memo: commit
# security_passwords_as_hex REPO: every password a form posts crosses the
# host's firewall as hex, so the firewall cannot refuse it for what it holds.
#
# Done when a tracked PasswordField.php decodes hex, a tracked script rewrites
# the form's entries in the "formdata" event and some page loads it, every
# posted password input carries data-send-as-hex, and each of those field
# names is read through PasswordField::read.
#
# A password input with no name= is never posted (a passphrase used only in
# the browser), so it is not counted.
set -uo pipefail
. "$(dirname "${BASH_SOURCE[0]}")/../lib.sh"
need_repo "${1:-}"

reader="$(git -C "$REPO" ls-files -- '*PasswordField.php' 2>/dev/null | grep -Ev '^(vendor|Tests|tests)/' | head -1)"
[ -n "$reader" ] || not_yet "no PasswordField class: a posted password is read only as typed, which the host's firewall can refuse"
grep -q 'hex2bin' "$REPO/$reader" || not_yet "$reader does not decode hex"

script="$(git -C "$REPO" ls-files -z -- '*.js' 2>/dev/null \
  | grep -zEv '^(vendor|node_modules|Tests|tests)/' \
  | (cd "$REPO" && xargs -0 -r grep -l 'data-send-as-hex' 2>/dev/null) | head -1)"
[ -n "$script" ] || not_yet "no tracked script sends data-send-as-hex fields as hex"
grep -q 'formdata' "$REPO/$script" \
  || not_yet "$script does not use the formdata event; changing the field itself makes a password manager save the hex"
loaded="$(php_hits "$(basename "$script" .js)\\.js")"
[ -n "$loaded" ] || not_yet "$script is there, but no page loads it"

inputs="$(php_hits '<input[^>]*type="password"' | grep -E 'name="[^"]+"' || true)"
[ -n "$inputs" ] || unknown "no posted password field found in tracked PHP: cannot tell which forms to read"

bare="$(printf '%s\n' "$inputs" | grep -v 'data-send-as-hex' || true)"
[ -z "$bare" ] || not_yet "$(first_hit "$bare") posts a password as typed: its input has no data-send-as-hex"

names="$(printf '%s\n' "$inputs" | grep -Eo 'name="[^"]+"' | cut -d'"' -f2 | sort -u)"
for name in $names; do
  read_by="$(php_hits "PasswordField::read\\([^)]*['\"]${name}['\"]")"
  [ -n "$read_by" ] || not_yet "the field '$name' is sent as hex, but nothing reads it through PasswordField::read"
done

pass "$(printf '%s\n' "$names" | wc -l) password field(s) in $(files_of "$inputs" | wc -l) file(s) go as hex ($script) and are read by $reader"
