---
title: The database is dumped every day
status: proven
whose_move: agent
check: db_dumped_daily
model: opus
deploys: agent
---
A site's database is the one part of it that git does not hold. A careless
migration, generated code that drops a table, or an SQL injection can empty
it in a second. DreamHost keeps about five days of its own database
backups and says they are not guaranteed.

So the site's server dumps the database every night and keeps the newest
few. The dumps live on the server at

    ~/db-backups/<site>/<site>-<UTC time>.sql.gz

beside one script, `backup-NN-<site>.sh`, where `<site>` is the name of the
site's checkout and `NN` is how many dumps it keeps. The script reads both
from its own name, and the cron line names the script, so a directory
listing or `crontab -l` says which site is backed up and how many dumps
are kept.

A dump counts only when mysqldump finished it. Older ones are deleted only
after a finished one. When a dump comes out under half the size of the one
before, nothing is deleted from then on and the file `pruning-held` is left
beside the dumps: an emptied database must not push out the last good
dumps. A person looks, and removes that file when the smaller dump is
right.

This covers a dropped table or a bad migration. It does not cover anything
that runs code or a shell as the site's user, which can delete the dumps
too. The next step is for that.

The check asks the server, without opening a dump: done when the site has
one backup script, the same as `tools/db-backup/backup.sh` in mg's
checkout, the newest dump is under 26 hours old, no more are kept than the
name says, and neither `pruning-held` nor `last-problem` is there.
DreamHost servers only; any other gets "could not tell". A site with no
database files this step's NAh issue.

## How to do it

Run everything from inside the site's checkout. Nothing is committed in the
site's repo.

1. `~/work/rob/mg.robnugen.com/tools/db-backup/install.sh --dry-run`. It
   says what it would put on the server and changes nothing.
2. Ask Rob how many dumps this site keeps, unless he has said. Without an
   answer it is 7.
3. The same command without `--dry-run`, with `--keep=<number>` when the
   number is not 7. It puts the script and one cron line on the server and
   runs the script once. Show what it prints.
   - "the first run made a dump": go on.
   - Anything else: stop and tell Rob, with the script's words. Nothing
     here is to be fixed by hand on the server.
4. Run this step's check.
5. `~/work/rob/mg.robnugen.com/tools/site-standards/scan.sh <shortcode>`, so
   the page shows it.

When the script in mg's checkout changes, this step opens again for every
site: run the same command again, with no `--keep`, and the site keeps the
number it had.

Never open, copy, list the contents of or download a dump: it holds every
row the site has. Never run a command on the server yourself for this
step. Restoring is Rob's: `gunzip -c <dump> | mysql` on the server, or
through the tunnel `tools/db-open/db-open.sh --mysql` opens.
