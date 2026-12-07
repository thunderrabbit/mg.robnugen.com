---
title: Superglobals are read through the Request object
status: proven
whose_move: agent
check: mlaphp_superglobals_via_request
deploys: agent
---
Chapter 5, the other half. `no_global_keyword` removes `global $x` and
`$GLOBALS`; MLAPHP chapter 5 also replaces the superglobals (`$_GET`,
`$_POST`, `$_COOKIE`, `$_SERVER`, `$_FILES`, `$_ENV`, `$_REQUEST`,
`$_SESSION`) with a request object that is built once and passed in. The
template already ships that object: `classes/Mlaphp/Request.php` (Paul M.
Jones's PHP 8.1+ version), built in `prepend.php` as `$mla_request`.

The check passes when no tracked PHP file outside `vendor/`, `Tests/` and
`classes/Mlaphp/Request.php` names a superglobal or calls `filter_input()`
or `filter_input_array()`.

Not counted: a read above a script's own include of `prepend.php`. A script
that answers before anything is loaded (a CORS preflight, a refused method)
has no Request object yet and reads `$_SERVER` there. Keep such lines few,
and put nothing above the include that could wait until after it.

Not part of this step: the request body. A script that reads `php://input`
(a JSON API) keeps doing so; the Request object does not carry the body.

## How to do it

1. List them: `git ls-files -z '*.php' ':!:vendor/**' ':!:Tests/**'
   ':!:classes/Mlaphp/Request.php' | xargs -0 grep -nE
   '\$_(GET|POST|COOKIE|SERVER|FILES|ENV|REQUEST|SESSION)\b|\bfilter_input'`.
2. In a page script, read `$mla_request->get[...]`, `->post[...]`,
   `->cookie[...]`, `->server[...]`, `->files[...]`, and
   `$mla_request->session[...]` for the session. Each script that uses it
   names `$mla_request` in its PHPStan docblock, like `$config`.
3. A script that does not include `prepend.php` (a webhook, a registration
   page that runs before setup) builds its own `new \Mlaphp\Request()` near
   the top, once. A command-line script reads its arguments from `$argv`.
4. In a class, take `\Mlaphp\Request` as a constructor argument or a method
   parameter, never `new \Mlaphp\Request()` inside it. A class that needs
   one value (the visitor's address, the host name) can take that value
   instead of the whole object.
5. A template that reads a superglobal gets the value set on it by its page
   script, like any other template variable.
6. **What changes in behaviour, and how to stay safe:**
   - `get`, `post`, `cookie`, `server`, `files`, `env` and `request` are
     **copies taken when the object is built**. Code that writes to `$_POST`
     or `$_GET` and reads it back later must read and write the same place;
     look for writes first
     (`grep -nE '\$_(GET|POST|COOKIE)\[[^]]*\]\s*=[^=]'`).
   - `session` is a **reference** to `$_SESSION`, looked up on each use, so
     `$mla_request->session['x'] = ...` and `unset(...)` land in the real
     session, and the object may be built before the session starts. Only
     reading `->session` before the session has started throws
     `DomainException`.
   - A value read as `$_GET['x'] ?? null` reads the same as
     `$mla_request->get['x'] ?? null`. PHPStan sees it as `mixed`, so keep
     the site's typed reader where it has one.
7. Work one directory at a time, one commit each. Most uses sit in POST
   handlers, which a check that loads pages does not reach: for each handler
   run the test that posts to it, or submit its form on the test domain. A
   missing CSRF token is a 403, so a broken form shows at once.
8. Run the suite, PHPStan and phpcs, then deploy.
