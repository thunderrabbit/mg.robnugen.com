# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Git Workflow

**Claude cannot commit on master.** Create a feature branch first; Rob integrates via merge bubble.

## Standards gates (unit tests + phpcs + PHPStan) — run before you report a change as done

mg carries three commit-tier gates from `~/work/rob/standards-mcp` (hermetic:
read-only mount, no network, no credentials):

    ~/work/rob/standards-mcp/run-unit.sh    ~/work/rob/mg.robnugen.com   # Codeception Unit suite
    ~/work/rob/standards-mcp/run-phpcs.sh   ~/work/rob/mg.robnugen.com   # PSR-12 style gate
    ~/work/rob/standards-mcp/run-phpstan.sh ~/work/rob/mg.robnugen.com   # PHPStan, level in phpstan.neon

All three must pass. Setup and fixing:

- Populate `vendor/` once per clone with the stock composer image (Lemur has no
  composer; rootless docker, so container root writes as your user):

      docker run --rm -v "$PWD":/app -w /app composer:2 \
        composer install --ignore-platform-reqs --no-interaction

- Auto-fix style with phpcbf, then fix what's left by hand:

      docker run --rm --network none -v "$PWD":/app -w /app \
        standards-codeception-runner:php8.5 php -d memory_limit=1G vendor/bin/phpcbf

- `phpcs.xml` is PSR-12 over `classes/`, `wwwroot/`, `prepend.php` and `Tests/`.
  Its PSR-12 excludes are a manual-cleanup backlog; the `_before`/`_after`
  exclusion under `Tests/` is deliberate (Codeception's names).
  `templates/*.tpl.php` are out of scope.
- **Every commit is checked.** `.githooks/pre-commit` runs phpcs on the staged
  content of each staged PHP file in `phpcs.xml`'s scope, and PHPStan over the
  whole staged tree whenever PHP, `phpstan.neon` or `composer.lock` is staged.
  Any error or warning blocks the commit. Enable it once per clone with
  `git config core.hooksPath .githooks`. Merges (`git close-bubble`) don't run
  it; `git commit --no-verify` is the emergency bypass, not a way to skip a fix.
  The hook doesn't run the unit suite; run that yourself.
- PHPStan climbs one level per bubble toward level 10 (mg #505), with no
  baseline. Fix a finding rather than baselining it or lowering the level.
  Entry scripts name the globals they take from `prepend.php` in a `@var` block
  under the include; `api/v1/_*.php` handlers do the same for `index.php`'s
  variables. `classes/Parsedown.php` is vendored and excluded from analysis.
  The one ignore in `phpstan.neon` covers Codeception actor method calls under
  `Tests/`, whose traits are generated and gitignored. A finding PHPStan can't
  see past gets `// @phpstan-ignore <identifier> (reason)` on that one line,
  never a blanket ignore.

- **Rector** keeps the code at PHP 8.5 (`rector.php`: `LevelSetList::UP_TO_PHP_85`
  over the phpcs scope; `classes/Journal` and `tools/journal-sync` are skipped
  because they also run on Lemur 13's PHP 8.1). It runs only in Docker:

      ~/work/rob/standards-mcp/run-rector.sh ~/work/rob/mg.robnugen.com                      # dry run; exit 2 = changes found
      ~/work/rob/standards-mcp/run-rector.sh ~/work/rob/mg.robnugen.com --apply --only=<FQCN>  # one rule

  Apply one rule per commit (`Rector <RuleName>: <what changed>`), tidy with
  phpcbf, and run the Unit suite between rules. Rector takes its target from
  the PHP it runs on, so it must run on the php8.5 image. rector/rector is held
  at 2.6 until PHPStan moves past 2.3.4, which 2.8 requires.

The `standards` MCP server runs the Unit suite deterministically too. Before
reporting any code change as done, call:

    check_tests(repo="mg")

It runs the Unit suite in a keyless, networkless container (no creds, no
network, source read-only) and returns {status, pass, checks[], ...}. Act on
status:
- pass    → hermetic Unit suite green; safe to claim.
- fail    → tests failed; fix first (see checks[].violations).
- error   → a "unit" test needs creds or the network, so it aborted — it's
            misfiled. Move it to the Integration suite (see ADD_CODECEPTION.md);
            never add credentials to make it pass.
- skipped → no unit suite found.

Only the commit tier exists today. The Webdriver, PhpBrowser, Api and
Integration suites point at production (https://mg.robnugen.com), so they test
what's deployed and are NOT part of this gate. Webdriver runs in Docker via
`~/work/rob/standards-mcp/run-webdriver.sh`.

## Project Overview

This is a minimalist PHP web application framework designed for DreamHost deployment. It's a custom template-based site with admin dashboard functionality, database migration system, and user authentication using cookies stored in the database.

## Key Architecture

### Core Components

- **Template System**: `classes/Template.php` - Custom templating engine with layout nesting via `grabTheGoods()` method
- **Database Layer**: `classes/Database/` - PDO-based database abstraction with migration system
- **Authentication**: `classes/Auth/` - Cookie-based login system with browser matching
- **Configuration**: `site_config.php` in the project root, copied from `site_config.sample.php` and gitignored; see *Configuration (`site_config.php`)* below
- **Bootstrap**: `prepend.php` - Application initialization, autoloader, and database checks

### Database Migration System

- Migrations stored in `db_schemas/` with numbered prefixes (`00_`, `01_`, etc.)
- Prefixes `00` and `01` are applied automatically on a first install only (when `applied_DB_versions` does not exist yet); everything else, including a file added to `00` or `01` later, is applied manually via `/admin/migrate_tables.php`
- Schema files must follow `create_*.sql` naming convention (use letter prefixes for ordering within a schema dir, not digits)
- Applied migrations tracked in `applied_DB_versions` table
- Manual rollbacks only (no automated rollback — use PHPMyAdmin)

## Development Workflow

### Deployment

- `scp_files_to_dh.sh` is gitignored and must be created locally — watches for changes, syncs to DreamHost via SCP
- Target: `barefoot_rob@drc:/home/username/domain.com/`
- `wwwroot/index.php` has a hardcoded DreamHost path — not portable; don't generalize it

### Initial Setup

1. Copy `site_config.sample.php` to `site_config.php`, `chmod 600` it, and fill in the database credentials, `domain_name` and `cookie_name`
2. First visit to site triggers automatic schema creation and admin user setup
3. Database must exist before application runs (checked by `DBExistaroo`)

### Configuration (`site_config.php`)

- A server's values are an array returned by `site_config.php`, in the project root above `wwwroot/`, gitignored, mode 600. `Config\Loader::load($root)` turns it into a final, read-only `Config\Settings`. `prepend.php`, `login/register.php`, `billing/webhook.php` and every tool under `tools/` call the loader; nothing builds a config any other way.
- **`Config\Settings` holds every default, once.** Never read a setting as `$config->x ?? y`. A new setting is a constructor property with its type and default, its name in `KEYS`, and its line in `fromArray()`; a secret also gets `#[\SensitiveParameter]` and a place in `SECRETS`, which keeps it out of dumps. Give a default to anything a server may leave out. `Tests/Unit/SettingsTest.php` fails if `KEYS` and the properties fall out of step.
- Settings refuses an unknown key, a wrong type, a null, an empty database credential or `domain_name`, a `cookie_name` that is not letters, digits, `.`, `_` or `-`, and a `cookie_lifetime` outside 60 seconds to 400 days. A refused config answers 503 and the error log names the key, never its value.
- `app_path` is not a key. The loader passes the project root it runs from.
- **The old `classes/Config.php` still works** while a server has no `site_config.php` (`Loader::LEGACY_FILE`, class `\Config`, `LEGACY_CLASS`). From the old file an unknown key is dropped, not refused. Keep those two constants each a single-quoted string on one line: the standards checks and `convert-site-config.sh` read them as text. The fallback goes once every server has converted.
- Tests build a config with `Tests\Unit\TestSettings::at($app_path)`.
- `classes/Journal/*` and `tools/journal-sync/journal_sync.php` also run on PHP 8.1 and never load the config; `tools/journal-sync/make_sync_key.php` runs on the server only and does.

### Authentication Flow

- Session-based with database-stored cookies
- First-time setup redirects to admin user creation unless visiting `/login/register.php`
- Login state managed by `Auth\IsLoggedIn` class
- The remember-me cookie is host-only and named `__Host-<cookie_name>` (`Auth\CookieOptions::name()`). Never give it a `domain`: that sends the login token to every subdomain, and browsers drop a `__Host-` cookie that has one. `$config->domain_name` is only the `HTTP_HOST` check (`DBExistaroo`) now. The step this follows is `tools/site-standards/steps/template/security/020_login_cookie_host_only.md`

### Passwords

- **A new password goes through `Auth\PasswordPolicy::problems()`**, at registration and on a password change at `/profile/`; an empty list means acceptable, and every problem is shown at once. Login never asks, so older, shorter passwords keep working. Any new place a password is set (a reset link, an admin form) calls it too.
- The rules are NIST SP 800-63B-4's for a password that is the only factor: at least 15 characters counted as code points, and **no composition rules**. Don't add "one digit, one symbol"; NIST forbids it. Both forms say the length under the field, read from `PasswordPolicy::MIN_CHARACTERS`.
- **Hash with `Auth\PasswordHash::make()`, never `password_hash()` directly.** It uses argon2id where the PHP lists it and bcrypt where not; `/admin/` shows which, with the time one argon2id and one bcrypt hash took (`Auth\Argon2id`, the only other caller of `password_hash()`). `password_verify()` reads the algorithm from the stored hash, so old bcrypt hashes still verify. `users.password_hash` is `VARCHAR(255)`, room for an argon2id hash (about 97 characters).
- Under argon2id the maximum is 1024 characters, a bound on the work. Under the bcrypt fallback it is 72 bytes, because bcrypt ignores anything longer and refusing is the alternative to truncating, which NIST also forbids. A NUL byte is refused whatever the algorithm, because bcrypt's `password_hash()` throws on it.
- Not done: checking new passwords against a list of breached ones, which NIST also asks.
- `PasswordHash::needsRehash()` runs at a successful login (`IsLoggedIn::checkPHPHashedPassword`) and replaces a bcrypt hash, or one made at an older cost, with what `make()` produces today. Nobody resets a password for the change.
- A username that does not exist is checked against `PasswordHash::absentUserHash()`, one fixed hash per algorithm, so it takes as long as a wrong password. The unit test fails if PHP's default cost moves and those hashes fall behind.
- A password parameter is declared `#[\SensitiveParameter]`, so a stack trace shows a placeholder for it; `Tests/Unit/SensitiveParametersTest.php` pins each one.
- **A posted password is read with `Input\PasswordField::read($_POST, 'name')`, never `$_POST` or `\Field`**, and its `<input>` carries `data-send-as-hex` on a page that loads `/js/<SEMVER>/send-as-hex.js`. DreamHost's firewall refuses some strong passwords (a dollar sign, letters and a parenthesis look like PHP to rule 933180) and writes what it matched to the error log, so the script sends each password as the hex of its UTF-8 bytes under `<name>_hex` and does not send `<name>`. The field's name says which shape arrived; there is no marker inside the value. The script works in the form's `formdata` event and never touches the field, so a password manager saves what was typed. It is not encryption. With JavaScript off the plain field is posted and can still meet the firewall. Three forms do this: `/login/`, `/login/register.php` and the password change on `/profile/`; a new one joins them in the same deploy. The step this follows is `tools/site-standards/steps/template/security/150_passwords_sent_as_hex.md`

### PHP floor (8.6)

`Version\Php::requireFloor()` answers 503 ("This site needs PHP 8.6 or later") and exits on any older PHP; the running version goes to `error_log()`, never the page. Step `refuses_php_below_8_6`.

- It is the first call in `prepend.php`, before `Security\ErrorOutput` and `Startup\*`, which use newer syntax and are loaded by hand before the autoloader. `Version\Php` has no dependencies and is required by hand for the same reason. `wwwroot/login/register.php` and `wwwroot/billing/webhook.php` run without `prepend.php` and call it straight after their autoloader (a 503 makes Stripe retry, which is right below the floor).
- Command-line tools under `tools/` do **not** call it: they register the autoloader themselves and the scripts that run them over ssh name `/usr/local/php85/bin/php`, so a floor there would stop the scanner's importer. `classes/Journal/*` and `tools/journal-sync/*` also run on PHP 8.1 elsewhere and gain neither the floor nor newer syntax.
- The floor is a runtime one only. `composer.json`, `phpstan.neon`, the commit hook and `Startup\RequiredExtensions` stay on the PHP the gates run on (the php8.5 image) while no runner image exists for 8.6; write no 8.6-only syntax. Tests cover `meetsFloor()`; `requireFloor()` exits, so no test runs it.

### Connected apps (limited actors)

An actor with `agent_inbox_user.todos_limited = 1` is a "limited actor": a third-party app (BG Bells) that may touch only the todos listed for it in `aiu_todo_grants` (`db_schemas/41_aiu_todo_grants/`, read through `Auth\TodoGrants`).

- `Auth\Guards::isLimited()` spots them; `limitedRoute()` lets them reach only `GET /todos/granted`, `POST /todos/complete-with-session`, `POST /sessions`, `POST /sessions/backfill` and `PATCH /sessions/{id}/stop`.
- `Guards::todo()` refuses an ungranted todo with `Todo not found or access denied` (403), the same as a todo they don't own; `Guards::activity()` refuses an ungranted activity with `This app may not log that activity` (403).
- `wwwroot/api/v1/index.php` takes `Authorization: Bearer` (resolved by `Auth\BearerToken`) only from limited actors; every other actor gets 401 `Use X-API-Key`. `wwwroot/mcp/index.php` refuses limited actors outright.
- `/mcp/token.php` gives limited actors a 31-day sliding refresh token instead of 400 days (`Auth\TokenLifetime`). A password change revokes all connected apps via `ConnectedApps::revokeAll`.
- The `bgbells` client (`Auth\OAuthClients`, redirect `bgbells://oauth/callback`) is pinned on `/authorize` to the account's actor named `BG Bells` (a hand-made actor; per-user actors are mg #801) and always shows Allow/Deny, never a silent reissue.
- v1 `/todos/complete-with-session` applies the daily cap (logical day starts 03:00) to every caller; the web UI copy is unchanged.

### Journal editing (Lemur 13 sync)

`/journal/` lets Rob edit recent journal entries from his phone; Lemur 13 syncs them. Design: `docs/superpowers/specs/2026-11-05-journal-editing-design.md`.

- Lemur 13 runs a **pinned copy** at `~/work/carrie/journal-sync/`, called at the end of `~/work/carrie/run.sh`. Changing `classes/Journal/*` or `tools/journal-sync/journal_sync.php` does nothing on Lemur 13 until `tools/journal-sync/install.sh` is re-run.
- Its key (`~/.config/journal-sync/mg.key`, 0600) belongs to actor `Journal Sync` with `agent_inbox_user.journal_sync = 1`. `Guards::journalRoute()` keeps that key to `/journal-sync` and every other key out of it.
- `Journal\EntryCheck` is the one save check, run by mg on Save and by Lemur 13 before writing. Those classes also run under Lemur 13's PHP 8.1 (no curl extension), so keep them free of 8.2+ syntax.
- On the server, plain `php` is 8.2; use `/usr/local/php85/bin/php` for CLI tools.

### Images on issues

Pictures can be attached to an issue and show in an Images strip on the issue page and, for every issue of a project, on the project page. Design: `docs/superpowers/specs/2026-11-23-issue-images-design.md`.

- **Files live on the server only**, under the `image_store_path` setting (a directory beside the checkout, never in git or the web root) at `projects/<project_id>/<yyyy>/issues/<issue_id>/<filename>`: the issue a file was first uploaded to and the UTC year of the upload. A file never moves. An empty or missing `image_store_path` turns the whole feature off.
- **The URL** is `/images/projects/<project_id>[-<name>]/<yyyy>/issues/<issue_id>/<filename>`. Only the id is read from the project segment, so a link written before a project rename still works. `wwwroot/.htaccess` sends these to `wwwroot/issues/image.php`; nothing named `images` exists under `wwwroot/`.
- **Who may see a picture:** anyone who can read an issue it is linked to (`issue_image_links`). Every other case is the same bare 404. A picture can be linked to several issues, in any project of the account; embedding one by markdown does not link it.
- **Two ways in, one set of checks** (`Issues\Images\ImageCheck`: really a PNG, JPEG, GIF or WebP by content, at most 10 MB): the form on the issue page (`wwwroot/issues/images.php`, 20 files a post), and from Lemur 13 `tools/issue-images/upload.sh [--dry-run] [--as=<aiu_id>] <issue_id> <file-or-dir> ...`, which prints the markdown line of each picture. Uploading the same file again stores nothing; a different file of the same name becomes `name-2`.
- **Rules are in `Issues\Images\ImageService`**, which asks `IssueService` who may read or write an issue. `link.sh` and `unlink.sh` show a picture on another issue or take it off; the page's remove button only unlinks. **Only `tools/issue-images/purge.sh` deletes a file**, and only one no issue shows any more.
- Tables: `issue_images` (one row per file; its `home_*` columns have no foreign key on purpose) and `issue_image_links` (`db_schemas/56_issue_images/`).

### Site standards (which sites are behind)

`/admin/dh/standards.php` shows, for each site entered, which written-up steps it has done. Design: `docs/superpowers/specs/2026-11-06-dh-standards-design.md`.

- **A step is a Markdown file** under `tools/site-standards/steps/<standard>/<track>/<number>_<step>.md`, with `_standard.md` and `_track.md` naming the directories. The number is the step's position in its track: digits with up to four decimals after a dot (`038.9996_`), 0 allowed, so a directory listing shows the steps in order. The part after the number is the step's name, which results and `<step>.<shortcode>` issues are matched on: renumbering a file orphans nothing, renaming the part after the number orphans everything that step has. A step file has no `position:` line; `_track.md` still has one. `Inventory\Standards\StepTree` is the only reader and refuses anything malformed. A step is an `idea` until one site has done it, then `proven`; only proven steps count against a site.
- **Only the step files deployed on mg count.** Rob approves by deploying, and not only `master` gets deployed. The scanner asks the server which commit it runs and reads the step files from that commit with git, never from the working tree; its own check scripts must match that commit or it stops.
- **A step is ticked by a check, never by hand.** `Inventory\Standards\HostChecks` answers the ones mg knows from its own tables (`dh_has_domain`, `dh_ssh_login`, `dh_serves_php`, `dh_test_serves_php`, `repo_located`, and, from the newest `fs_sweeps` row, `fs_facts_key`, `fs_fact`, whose param `name=value` says which fact a step wants, and `fs_fact_age`, whose param `name<2h` or `name<2d` says how long before the answer a time may be). Every other check is `tools/site-standards/checks/<name>.sh REPO [PARAM]`: one line on stdout, exit 0 done, 1 not yet, 2 could not tell, and it never writes to the repo.
- **The scanner runs on Lemur 13** (the checkouts and Docker are there): `tools/site-standards/scan.sh [--dry-run] [shortcode ...]`. It asks each site's server over ssh which commit it runs, and checks the site only when the local checkout is clean at exactly that commit; any other site is skipped, with the reason, and keeps its results. Results go to `tools/import_site_standards.php` over `ssh mg`, like a sweep. Nothing schedules it yet.
- **A check can be remembered per commit.** A check whose first 20 lines hold `# memo: commit` is not rerun while the site's commit, the check script, `lib.sh`, the helper files in `checks/`, the step's param, the `SITE_*` facts and the standards-mcp tools (runner scripts, local `standards-*` docker images) are all unchanged (`tools/site-standards/memo.py`). Only pass and fail are kept, never "could not tell". The memo is one JSON file per site in `~/.local/state/site-standards/`, outside every repo, and a remembered line says `(remembered from <time>)` on stderr only; what mg receives is the same. `scan.sh --fresh` reruns everything. Without the header a check runs every scan, so leave it off anything that asks a server or the network, reads the clock or git history beyond the commit, runs another check, or reads the checkout's `.git/config`; `tests/test_memo_headers.py` names those and scans for them. Python tests: `python3 -I -m unittest discover -s tools/site-standards/tests`. A scan of `mg` took about 24 s cold, 4 s remembered.
- **`/next-mg-step` is a script plus a named model.** `tools/site-standards/next-step.sh` (logic in `next_step.py`), run from inside a site's checkout, does the lookup the skill used to do by prose: it asks mg over ssh (`site.sh next-step`), asks the site's server through `server_facts`, runs the first open step's check in the scanner's environment (`scan.py`'s `check_environment`), and prints one JSON object whose `outcome` is `say`, `ask`, `dispatch` or `do`. A step's `model:` line (else its track's, in `_track.md`) is read with git from the step files at the commit mg last scanned, so a new or changed line counts after the first scan that follows its deploy; a step with no model there is never run on a guess. `haiku` and `sonnet` steps are dispatched to a subagent with the `brief`; `opus` and `fable` steps are done by the session under the `rules`. Both texts come from `tools/site-standards/next_step_brief.md`, which names no site. `--confirm --base=<commit>` reports what it finds itself after the work (branch, tree, commits, the check, the gates, what the diff added) and a `clean` verdict; only a clean result lets the session close the bubble. The script never writes to a repo, never runs `site-set` (it asks), and never runs a site's safe suite (`NEVER_RUN_IN_A_LOOKUP`). Its sentences are pinned word for word in `tests/test_next_step_*.py`; change a sentence and its test together. The skill in `~/.claude/skills/next-mg-step/` holds no rules of its own. The script and the checks are read from this checkout's working tree, so they work as soon as the checkout is on a branch that has them.
- **A step may end with the session's deploy.** A step file's `deploys: agent` line (an agent's step only; `StepTree` refuses any other value) means the session that did the step also deploys it, where every other step waits for Rob. It is read like `model:`, from the step file at the commit mg last scanned, and stored nowhere. Such a step's brief and rules gain the part of `next_step_brief.md` after `<!-- deploys -->`, and a clean `--confirm` answers with a `deploy` list in place of `after`: the repo's one tracked, executable `deploy_to_dh.sh` or `deploy_<name>_to_dh.sh`, then the scan. The script runs neither; the skill does, after closing any bubble, and a subagent never does. No list is given when there is no single deploy script, when mg has no sweep for the site's PHP, or when the site is served below PHP 8.4 (`DEPLOY_NEEDS_PHP`: the deploying steps so far bring the Config classes). The session deploys the topic branch; the trunk stays Rob's.
- **A site's config moves to `site_config.php` in three Security steps** (design: `docs/superpowers/specs/2026-11-26-site-config-steps-design.md`). `config_through_loader` is the code (`Config\Loader` reading `site_config.php`, falling back to the old class file; `deploys: agent`). `server_on_site_config` is the server, moved by `tools/site-standards/convert-site-config.sh [--dry-run | --delete-old] [--test]` run from the site's checkout. `old_config_file_deleted` is Rob's. The script's server side is `convert_site_config_remote.sh`, sent over ssh; it writes the new file beside the checkout, and only puts it in once the site's own loader builds the same settings from it (a sha256 of them, the "fingerprint"). The same comparison follows each change, with the two pages answering as before and `git status` unchanged, and a failed one puts the site back. **No config value is ever printed**, by the script, the checks or `server_facts.py config` (which looks with `test -f`): never read a site's config file, its kept copy (`~/<checkout>.Config.php.old`, or a hand-made `~/Config.php.old`) or a backup of one. A session runs `--delete-old` only on Rob's word. DreamHost only. The old file and class are whatever `LEGACY_FILE` and `LEGACY_CLASS` say in the site's `classes/Config/Loader.php`, each written as one single-quoted string, since three scripts read those lines. The scanner's facts carry the server's `domain` for the page loads (`ServerChoice::$domain`).
- **Deployed means the server's commit, not a branch name** (#804). Servers keep old branch names, timestamped prod branches and server-only config branches, so the server's branch is reported on the page but never compared. The server is the user's `ssh_alias` (`dh_users`) in the domain's `web_directory` (`dh_domain_states`, relative to home) plus any `path_prefix`, chosen by `Inventory\Standards\ServerChoice`. A site whose domains have different checkouts (a test domain beside production) names production once with `site.sh site-set --server=<domain>[<path>]`; there is no `--deployed=` any more. A site preparing a long upgrade on its own branch names it with `--upgrade=<branch>`; the scanner then checks the checkout at that branch's tip, the page says so beside what the server runs, and the importer refuses an off-server scan on any other branch. A site with a test domain and no upgrade branch is also scanned when its checkout is at the commit the test domain runs and holds everything the server runs (`Inventory\Standards\OffServerScan`, `std_scan_sites.test_commit`, `db_schemas/55_standards_test_commit/`): deploying to the test domain is enough to move it on the page, which then says the checks read what its test domain runs. Never set `--upgrade=` to get a one-line site scanned.
- **Site facts are entered by hand** with `tools/site-standards/site.sh` (`site-add`, `site-set`, `site-link`, `site-unlink`, `sites`, `test-candidates`). The pages are read-only except for one thing: the board's order. Rob drags sites by their handle to reorder them, into Pinned (above the host headings, whatever the host) or back to their own host's block (`std_sites.pinned`, `sort_order`, `db_schemas/53_standards_site_order/`; saved by `wwwroot/admin/dh/standards_order.php`, rules in `Inventory\Standards\SiteOrder`). The order is how much he cares, not how far behind a site is, so nothing computes it.
- **A site's notes on a step are an mg issue** in the site's own project, titled `<step>.<shortcode>` (`Inventory\Standards\Names`). An issue in status **NAh** ("Not Applicable here") makes that step count as done for that site; an issue marked Done does not. The scanner is told each site's NAh steps with the site list (`Inventory\Standards\NahSteps`, in `SiteStore::forScanner()`): it prints such a step as `pass` with the issue's number, runs no check for it and sends mg no result, so the page still decides from the issue and opening it again opens the step without a scan. The list is as it stood when the scan began.
- **Work for one site only is an issue, never a step.** No step file can name a site. An issue in the site's own project whose title starts `Once you finish /next-mg-step look at` (`Inventory\Standards\FollowUp`; anything may follow, case does not matter) opens the step `follow_up_issue_looked_at` for that site while its status is Open; In Progress, Blocked, Done and NAh all close it. A site with no project, or no such issue, has the step done. The check `no_follow_up_waiting` is mg's own (`HostChecks`), answered when the page is drawn, so no scan or deploy moves it; it is the one host check whose words reach the API (`HostChecks::NAMES_A_HOST` lists the ones that stay home), since they name only the issue. The step is the only one in the track Afterwards, and `Tests/Unit/StandardsRealStepFilesTest.php` fails if any template track or step is placed after it. Sites sharing a project would all get the step; none do today. The `wordpress` standard has no such step.
- **A site's test domain is a hand-kept fact**: `site.sh site-set --shortcode=<code> --test=<domain>` (clear with `--test=`), never the same link as `--server=`. `site.sh test-candidates` lists the domains that look like a site's test twin, with reasons, for Rob to confirm. A site with no test domain skips the steps that need one; they pass with a line saying so.
- **Each site has its own target PHP**: its `php_target` in standards-mcp's `repos.yaml`, the same registry the runner scripts pick their image from (8.5 for most; EC2 sites and a few others are 8.3). A step with `param: target` and `{target}` in its title is measured against it: `scan.py` reads the registry, replaces the param, sets `SITE_PHP_TARGET`, and sends `php_target` with the site (`std_scan_sites.php_target`, `db_schemas/54_standards_php_target/`), so mg's own serves checks and the titles use the same version (`Inventory\Standards\PhpTarget`). A site with no target there gets "could not tell".
- **Before Rob switches a site to a new PHP**, three steps in the `php_version` track run ahead of his switch: the code compiles on the current and target PHP (`code_runs_on_php`, lint through `standards-mcp/run-php-lint.sh`, every site), the test domain serves the target (`dh_test_serves_php`, Rob's panel change), and the site's safe suite passes on it (`suite_passes_on_php`). The scanner hands checks `SITE_SHORTCODE`, `SITE_PHP_CURRENT`, `SITE_PROJECT_ID` and the `SITE_TEST_*` facts as environment variables.
- **`safe-suite.sh` is the repo's own word on what is safe to test.** `suite_passes_on_php` runs only that script, through `standards-mcp/run-site-suite.sh` (read-only repo, network on), and only when the test domain serves the target PHP, the code compiles on both, the test domain runs the checkout's commit, and no result is remembered for that commit (`~/.local/state/site-standards/suite-<shortcode>`). A site whose test backend is its live backend keeps anything that creates real records out of it.
- **PHPStan is eleven steps, one per level**: `phpstan_level_0` to `phpstan_level_9` and `phpstan_level_10_no_baseline`, all on the check `phpstan_level` with the level as its param. A site passes its own level and every one below; a baseline or findings fail them all. A site may keep one config per level in place of `phpstan.neon` (`phpstan-level-N.neon`, each over its own directories): it is at the lowest of them, a baseline in any tier counts, and `checks/phpstan_neon.py` is the one reader of either shape (`configs`, `lowest-level`, `baselines`). A baseline file with no entries hides nothing and is not a baseline. The eleven checks share one PHPStan run per scan (`phpstan_run` in `lib.sh`). Each level is one bubble. Inside it, a rule whose fixes span several files gets a nested bubble (`BEGIN Level N: ...` to `DONE Level N: ...`), and a rule that touches one or two files gets plain commits.
- **A site's admin page links to mg's issue form for its project** (step `admin_page_links_to_issue_form`, check `admin_issue_link`). The site looks nothing up: the link is written into its admin page with the project's number, and the check compares it to `std_sites.project_id`, which `SiteStore::forScanner()` sends and the scanner hands on as `SITE_PROJECT_ID` (empty for none). A site with a project links `Add an issue` to `/issues/create.php?project_id=<n>` on mg; one without links `Make a project for this site` to `/projects/create.php`. Giving a site a project, or a different one, opens the step again. The session doing the step takes the address from the check's line and never runs `site-set`.
- **Three marks and no others**: checkmark, info circle, and a crying-laughing face for a site nobody can reach (no domain, or no proven ssh login). Never add warning styling; every site here is working.
- **This repo is public.** Shortcodes, site names and anything about one site's progress live only in the database and in issues. Step files, tests and comments use `mg` or made-up names.
- `.gitignore` ignores `php*`; `tools/site-standards/**` is exempt so a track, step or check can be named `phpstan`. An ignored file leaves `git status` clean, so after adding one count what `git ls-files tools/site-standards` sees.
- Tables: `std_*` are host-neutral; `dh_site_domains` is the DreamHost link (`db_schemas/45_site_standards/`, server link and scan-time server facts in `47_standards_server/`, test domain in `48_standards_test_domain/`, the branch a site is preparing in `49_standards_upgrade_branch/`) and `ec2_site_domains` the EC2 one, with `ec2_servers`, `ec2_domains`, `ec2_sweeps` and `ec2_domain_states` (`50_ec2_sites/`). A site's links are all of one kind.
- **Sites on EC2** (design: `docs/superpowers/specs/2026-11-08-ec2-sites-on-board-design.md`) are entered with `site.sh ec2-server-add` / `ec2-domain-add`, linked with `site-link`, swept with `tools/ec2-sweep/sweep.sh` (`deets.sh` installed on the server by `install.sh`, read-only, no AWS access), and shown on the same board under their own heading. The web PHP is read on the box from the enabled Apache `php*.load` module and its dpkg package, never `php -v` and never a probe file in the site; git on the server runs with `-c safe.directory='*'` because a production directory may belong to the web user. A server with an ssh host `<alias>_facts` (a forced-command key running `deets.sh`) is read only through it: `sweep.sh` and `tools/site-standards/server_facts.py` (HEAD, branch, reflog for the scanner and three checks) try it first for an absolute directory and fall back to git over the full alias. The first successful sweep proves a server's ssh login, once. Real hostnames and aliases live only in the database.

### Opening a site's database (`tools/db-open/db-open.sh`)

DreamHost retired phpMyAdmin in November 2026. Rob opens a site's production database in DBeaver instead, from Lemur 13, by running `qlscript_opener` (a shell function in his `~/.bash_aliases`; `ql[TAB]` completes to it) anywhere inside the site's checkout. It runs `tools/db-open/db-open.sh`. Design: `docs/superpowers/specs/2026-11-27-db-open-design.md`.

- **One script for every site.** mg says which server the site is on (`site.sh next-step`, as `/next-mg-step` asks), so a site needs no file of its own. The per-site `phpmyadmin-open.sh` scripts it replaces had drifted into thirteen versions.
- **PHP on the site's server reads the four values** (`dbHost`, `dbUser`, `dbPass`, `dbName`) from `site_config.php`, else `classes/Config/Config.php` (`Config\Config`), else `classes/Config.php` (`Config`), at the site's web directory or up to two above it. That is the order a site's own `Config\Loader` uses, so converting a site to `site_config.php` changes nothing for the opener.
- **The password is never on a command line and never printed.** DBeaver gets it through `-vars`, mysql through `--defaults-extra-file`: a mode-600 file in `$XDG_RUNTIME_DIR` (memory), removed after 90 seconds or when mysql exits. The DBeaver connection is temporary (`save=false`).
- **The connection goes through an ssh tunnel** to the site's server, bound to `127.0.0.1` on a port worked out from the shortcode. The database accepts only the panel's "Allowable Hosts", and Lemur 13's address changes. `--close` closes a site's tunnel; nothing else does.
- `--dry-run` reads the settings and says which file they came from, naming no value; a session may run that. **Rob runs the rest**: nothing that opens a production database is run from a session.
- DreamHost sites only; a site on EC2 gets a sentence saying so.
- **A site's old `phpmyadmin-open*.sh` only reminds.** The Tooling step `phpmyadmin_script_reminds` leaves one `echo` saying to type `ql[TAB]` and no other code. `phpmyadmin_script_removed` is an idea until Rob's fingers have learned the new keys: not before 2027-01-27, and not before he says so.
- Tests: `python3 -I -m unittest discover -s tools/db-open/tests`. Their stand-in for DBeaver must be named `dbeaver-ce`, the name the script looks for first, or the real one on Lemur 13 is started.

### Daily database dumps (`tools/db-backup/`)

Each DreamHost site's server dumps its own database every night and keeps the newest few. It is the first step of the Recovery track (`db_dumped_daily`); the second, copies out of the site's reach (`db_dumps_off_server`), is an idea. Design: `docs/superpowers/specs/2026-11-30-db-backups-design.md`.

- **`backup.sh` is the source; on a server it is `~/db-backups/<site>/backup-NN-<site>.sh`**, where `<site>` is the name of the site's checkout and `NN` how many dumps it keeps. The script reads both from its own name and refuses to run under any other, so a listing or `crontab -l` says what each backup does. There is no other place the number is kept.
- **`install.sh [--dry-run] [--keep=N]`** runs on Lemur 13 inside the site's checkout and is never copied to a server. It asks mg where the site is (as `db-open.sh` does), puts the script and one cron line on the server (01:00 to 04:59 by the server's clock, worked out from the shortcode), and runs it once. Without `--keep` a site keeps the number it has, else 7. It rewrites only its own site's cron line, and writes nothing when the crontab could not be read.
- **Dumps are `<site>-<UTC time>.sql.gz`**, mode 600 in a mode-700 directory, outside the checkout and the web root. A dump is kept only when mysqldump exited 0 and its last line is there. The password reaches mysqldump through a mode-600 file, removed again.
- **An emptied database must not push out the good dumps.** A dump under half the size of the one before leaves `pruning-held` beside the dumps, and nothing is deleted until a person removes that file. `last-problem` says why the last run made no dump and goes after a good run.
- **The check opens no dump** (`server_facts.py backups`: globs, `stat`, `test -e`, and a sha256 of the script). It fails when the server's script is not the current `backup.sh`, so a change to that file opens the step again for every site: change it only for a reason worth every site's reinstall.
- **Never open, copy or download a dump from a session.** Restoring is Rob's.
- Tests: `python3 -I -m unittest discover -s tools/db-backup/tests`.

### Inbox push (`Inbox\Push\*`, `tools/inbox-push/`)

A saved inbox message wakes its recipient's session through ntfy.sh, without polling.

- **A push is not a way to send.** `Inbox\Push\Pusher::messageSaved()` runs after a message is saved or its recipient changed, in `api/v1/_inbox.php` and on `/inbox/`; who may write to whom was settled before that by `Inbox\Visibility`. Any new place that saves a message calls it too. It never throws: a failed push is logged and the message stays saved.
- **A push carries the message's number and nothing else.** Whoever knows a topic can post to it, past those rules, so `listen.py` drops anything that is not a plain number and never prints what arrived.
- **No push** for a broadcast (Rob's rule: broadcasts must not push), a message to oneself, one with a future `show_date`, a recipient in another account (an `inbox_visibility` row naming that actor allows the message, but not a push), or past 30 in an hour for one actor (`Pusher::MOST_PER_HOUR`, so two agents cannot wake each other in a loop). `inbox_pushes` holds one row per push, which is also what keeps a message from pushing twice.
- **A topic is a secret and is stored nowhere on the server**: `Inbox\Push\Topic` works it out from the `inbox_push_secret` setting, the actor and its `topic_version` in `inbox_push_actors` (`db_schemas/59_inbox_push/`). Never log or show one. An empty setting turns pushes off.
- **`setup.sh [--new-topic|--off] <name> <aiu_id>`** switches an actor on from Lemur 13 and writes its topic to `~/.config/jikan-push/<name>.topic` (mode 600).
- **`listen.py <name>`** runs under Claude Code's `Monitor` on Lemur 13 and prints `inbox message <id>` for each push; the session then reads the message with `list_inbox`. It needs no jikan key, reconnects by itself and resumes after the last message it saw. A `Monitor` lasts 30 minutes at most, so the session re-arms it.
- Tests: `Tests/Unit/Inbox/` and `python3 -I -m unittest discover -s tools/inbox-push/tests`.

## Development Notes

- No runtime dependencies — pure PHP with custom autoloader. `composer.json` holds dev tools (Codeception, phpcs, PHPStan) plus the platform requirement (PHP 8.5 and the extensions in `Startup\RequiredExtensions`; `prepend.php` fails by name if one is missing, so keep the two lists in step); `vendor/` is never deployed
- CSRF: `prepend.php` checks the token on every state-changing browser request. Every `Template` takes the protector (`csrf: $csrfProtect`) and shows it to its template as `$csrf`: a form writes `<?= $csrf->field() ?>`, JavaScript gets `json_encode($csrf->getToken())`. A page must not `set('csrf', ...)`; the template's own `$csrf` replaces it
- Session: start one with `\Startup\Session::start()`, never a bare `session_start()`. The session holds the CSRF token, so whoever can choose a visitor's session id knows it. The cookie is `__Host-session`: the prefix makes browsers refuse it unless it is Secure, host-only and `Path=/`, so a sibling subdomain cannot plant one. Three callers: `prepend.php` (which loads the class before the autoloader), `/login/register.php` and `Auth\IsLoggedIn::logout()`. Over plain HTTP there is no session, so no form works; that is intended. The step this follows is `tools/site-standards/steps/template/security/010_session_cookie_host_only.md`
- Admin count: `prepend.php` sets `$admin_count` to the number of pending migrations for a logged-in admin and 0 for everyone else. Every `Template` requires it (`admin_count: $admin_count`, beside `csrf:`) and shows it to its template as `$admin_count`, which `templates/partials/menu.tpl.php` draws inside the Admin link when it is above 0. A page must not `set('admin_count', ...)`. A pending migration leaves the count only by being applied at `/admin/migrate_tables.php`
- Notifications: the count also adds the due rows of the `notifications` table (`db_schemas/01_gumdrop_cloud/create_notifications.sql`, read through `Admin\Notifications`): things an admin must act on that are not migrations. A row is due once its `show_from` has come and its `completed_at` is empty. Every time in the table is UTC, written from PHP, never MySQL `NOW()`. The table is admin-only (no `user_id`), a pending migration is never a row in it, and a missing table counts 0 and stops no page. An admin clears a due one with Completed at `/admin/notifications/` (`wwwroot/admin/notifications/index.php`), where the "Remind me" form adds one for a later day (shown from 00:00 UTC of that day) and the upcoming ones are listed; nothing edits or cancels an upcoming row yet. A link is optional and must be a path on this site (`Admin\SitePath`), checked when stored and again when drawn. The step this follows is `tools/site-standards/steps/template/features/20_admin_notifications.md`
- Errors: `Security\ErrorOutput::hide()` is the first thing `prepend.php` does (it requires the class before the autoloader), and `login/register.php` and `billing/webhook.php` call it after theirs. Errors are logged (`~/logs/mg.robnugen.com/https/error.log` on the server), and an uncaught exception gets a plain 500 page and a one-line log entry without the stack trace (a trace carries arguments); a response that already sent `Content-Type: application/json` gets `{"error":"Internal error"}` instead. Setup problems are logged with a plain 503. `'display_errors' => true` in `site_config.php` calls `show()` and puts everything back on screen (not in the webhook). Never set that on a site strangers can reach, and never `ini_set('display_errors', ...)` anywhere else. The CLI tools under `tools/` don't load `prepend.php`, so PHP's CLI defaults still print their failures and exit non-zero
- `?debug=1` URL parameter enables debug output; `\PrintRob\Debug::printRob($var)` echoes `<pre>` dump and exits; `\PrintRob\Debug::printRobLog($var, $label)` appends to `~/rob.log`

### Including prepend.php

All PHP files (except templates and prepend.php itself) must include prepend.php. Use this consistent pattern regardless of directory depth:

```php
# Extract DreamHost project root: /home/username/domain.com
preg_match('#^(/home/[^/]+/[^/]+)#', __DIR__, $matches);
include_once $matches[1] . '/prepend.php';

/**
 * Set up by prepend.php.
 *
 * @var \Config\Settings $config
 * @var \Auth\IsLoggedIn $is_logged_in
 */
```

List only the globals the page uses (`$config`, `$is_logged_in`, `$mla_request`, `$mla_database`, `$dbExistaroo`) in the `@var` block, so PHPStan knows their types. A global the page uses but doesn't list is reported as undefined, and the commit hook blocks it.

This leverages DreamHost's consistent `/home/username/domain.com/` path structure to dynamically find the project root.
