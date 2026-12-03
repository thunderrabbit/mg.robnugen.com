---
title: Passwords cross the host's firewall as hex
status: proven
whose_move: agent
check: security_passwords_as_hex
model: sonnet
deploys: agent
---
DreamHost's firewall (ModSecurity with the OWASP rules) reads every posted
field for attack patterns. A generated password holding a dollar sign, some
letters and a parenthesis looks to rule 933180 like PHP calling a function
through a variable. The request is refused with 418 before PHP runs, the
visitor sees a bare firewall page, and the matched part of the password is
written to the domain's `error.log` in plain text.

NIST SP 800-63B-4 says a verifier accepts every printing character and sets
no composition rules. The password policy obeys; the firewall in front of it
does not, so the site has a composition rule nobody wrote down. It applies
wherever a password is posted: registration, login and a password change.

The fix changes only the shape of the bytes in transit. The browser sends
each password field as the hex of its UTF-8 bytes under `<name>_hex` and
does not send `<name>`. Hex is only `0-9a-f`, which matches no rule. PHP
decodes it before the policy and the hash see it. This is not encryption and
adds no crypto: TLS and the password hash are unchanged.

Three choices matter, and the check reads for the last two:

- **The field's name says which shape arrived**, never a marker inside the
  value. A marker would make some real password decode into another one.
- **The script uses the form's `formdata` event** and leaves the field on
  the page alone. Overwriting the field's value, or removing its name, makes
  a password manager save the hex, or not offer to save at all.
- **Every form goes at once.** A password that can be set but not typed at
  login locks its owner out.

A browser with JavaScript off posts the plain field as before, and can still
meet the firewall. Nothing in PHP can help there.

The check reads tracked files. A `PasswordField.php` must decode hex, a
tracked script must handle `data-send-as-hex` fields in the `formdata` event
and be loaded by some page, every password `<input>` that has a `name` must
carry `data-send-as-hex`, and each of those names must be read through
`PasswordField::read`. A password input with no `name` is never posted and is
not counted. It reads one `<input>` per line.

## How to do it

mg did this in the bubble `Passwords reach PHP past the firewall`.

1. Add `Input\PasswordField` with `read(#[\SensitiveParameter] mixed $from,
   string $name): string`. When `<name>_hex` is in `$from` it is the only
   field read: valid hex (even length, hex digits only, not empty) is
   decoded with `hex2bin`, anything else gives `''`, never the plain field.
   Otherwise it returns the plain field as a string. Unit-test both shapes,
   a password of the refused shape, multi-byte UTF-8, bad hex, and a plain
   password that happens to be hex digits. If the site pins its sensitive
   parameters in a test, add this one.
2. Add `wwwroot/js/send-as-hex.js`: on `formdata`, for each
   `input[data-send-as-hex][name]` of the form that is in the entry list,
   set `<name>_hex` to the hex of `new TextEncoder().encode(value)` and
   delete `<name>`. Do nothing where `TextEncoder` or `FormDataEvent` is
   missing.
3. Read every posted password through `PasswordField::read`: `/login/`,
   `/login/register.php` (it runs without `prepend.php`, so it calls the
   class itself) and the password change on `/profile/`, including the
   confirmation field. Find any others with
   `git grep -n 'type="password"'`.
4. Put `data-send-as-hex` on each of those inputs and load the script on
   each of those pages. Do steps 3 and 4 for every form in the same deploy.
5. Run the site's gates, then this step's check.

Live check once it is deployed, which Rob does himself because it takes a
real login: log in with the existing password; the browser's network panel
shows `pass_hex` and no `pass` in the request. Change the password to one
holding `$abc(x)` and log in with it. The password manager offers to save
the password as typed, not the hex.
