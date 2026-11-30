# Daily database dumps (Recovery track)

Rob, 2026-11-30: start a disaster-recovery set of steps with the basic one,
a daily backup of each site's database, a few kept, older ones deleted
without anyone doing it.

## Why

What he is protecting against, in his words: "some vibe-coded slop dropping
the database or an attack because AI attacks are getting more common."

## Goals

- Every DreamHost site with a database has a dump of it from the last day.
- A site keeps its own number of dumps; older ones go by themselves.
- The standards page shows which sites have this, ticked by a check.
- A next step exists as an idea: copies off the server.

## Not in this work

- Copies anywhere but the site's own server (the idea step).
- A restore that has been tried, the files git does not hold
  (`site_config.php`, the image store), EC2 sites.

## Must not happen

- A dump or a database value is printed, read by a check, or put in a
  repo or the web root.
- An emptied database quietly replaces the good dumps. With 7 kept, a
  table dropped on Monday would leave no good dump by the next Monday.

## Approaches

- **A. Dump on the site's own server**, by the site user's cron. Covers a
  dropped table, a bad migration, an SQL injection. Does not cover
  anything that runs code or a shell as that user, since on DreamHost
  shared hosting the site's PHP is that user.
- **B. Lemur 13 pulls.** Out of the site's reach, but not daily on a
  laptop, and the agents most likely to write the slop run there.
- **C. A, plus a vault user** on DreamHost that fetches each site's newest
  dump through a key that can do only that.

**Rob picked A**, as the step to prove now, with off-server copies as an
idea step for the next level. A alone does not meet the attack half of the
why; the idea step is where that is answered.

## The design

Everything below is mgClaude's call unless it says Rob.

**Track.** A new track `recovery` ("Recovery", position 82, model sonnet)
under `steps/template/`, with two steps:

- `10_db_dumped_daily.md`: agent's move, check `db_dumped_daily`. It
  becomes proven when mg has done it.
- `20_db_dumps_off_server.md`: status `idea`, describing B and C and what
  each leaves uncovered. Its check answers "could not tell" until the step
  is designed.

A site with no database files the step's NAh issue.

**Two scripts** in `tools/db-backup/`, one for every site, as `db-open` is.

`backup.sh DIRECTORY` runs on the site's server, from cron:

1. Finds the four database values the way `db-open.sh` does (PHP reads
   `site_config.php`, else the old config class, at the web directory or up
   to two above).
2. Hands the password to `mysqldump` through a mode-600 defaults file,
   removed on exit. Never on a command line.
3. Dumps with `--single-transaction --no-tablespaces --routines
   --triggers`, gzipped, to `<name>-<UTC yyyymmdd-hhmmss>.sql.gz.partial`.
4. Renames it to `.sql.gz` only when mysqldump exited 0 and the dump ends
   with its `-- Dump completed` line.
5. Prunes to the newest N finished dumps, only after a good dump, and only
   when the new dump is at least half the size of the one before it.
   Otherwise it deletes nothing and writes one line to `last-problem`.

Dumps live in `~/db-backups/<checkout directory's name>/` on the server,
mode 700, files 600: beside the checkout, never in it or in the web root.
N is the number in that directory's `keep` file.

`install.sh [--dry-run] [--keep=N] [--shortcode=<code>]` runs on Lemur 13
from inside the site's checkout. It asks mg where the site is, copies
`backup.sh` to `~/db-backups/backup.sh` on the server, writes `keep`
(default 7), and adds one line to the user's crontab if it is not there: a
daily run at a minute and night hour worked out from the shortcode, so
sites on one server do not all dump at once. Running it again updates the
script and `keep` and adds no second cron line. It runs `backup.sh` once so
the first dump exists at once.

**The check.** `server_facts.py backups ALIAS DIRECTORY` asks the server
for three numbers with `ls` and `cat keep` and reads no dump: the newest
finished dump's time, how many there are, and N. `db_dumped_daily` passes
when the newest is under 26 hours old, there are no more than N, and
`last-problem` is absent or older than the newest dump. It also fails when
the server's `backup.sh` differs from the scanned commit's (a sha256), so
a fix reaches every site through the board. No memo header: it asks a
server and reads the clock.

**Who does it.** The session runs `install.sh`, as it runs
`convert-site-config.sh`: the dump is made by the server for the server,
and no value or row comes back to Lemur 13. The session never reads,
copies or lists the contents of a dump. Restoring is Rob's: the step file
says how (`gunzip -c <dump> | mysql`, through `db-open.sh --mysql`'s
tunnel).

**Tests.** `python3 -I -m unittest discover -s tools/db-backup/tests`, with
stand-ins for `ssh`, `mysqldump` and `crontab`: a good dump is kept and the
oldest pruned; a failed or cut-short dump leaves no `.sql.gz` and prunes
nothing; a dump under half the last one's size prunes nothing; the
password is in no argument list and no output; a second install adds no
second cron line. `test_server_facts.py` gains `backups`.

**Docs.** A short section in `CLAUDE.md`.

## Left to the builder

- The exact cron hour range and how the minute is worked out.
- The wording of each line the check and scripts print.
- Whether `backup.sh` shares the PHP snippet with `db-open.sh` by file or
  by copy (it must run on the server with nothing but itself).

## To verify while building

- That a DreamHost shared user's `mysqldump` works with those flags on the
  8.4 server, on mg first.
- What DreamHost's own panel restore keeps, noted in the idea step.
