---
title: The database was dumped in the last two hours
status: proven
whose_move: rob
check: fs_fact_age
param: newest_mysql_dump_at<2h
---
The database says which images exist and where each one is. Root's cron
job dumps it every hour. This step looks at when the newest dump file was
written, compared with when the server answered: one missed hour is
forgiven, a second is not.

It only says a dump was written. It does not say the dump is whole, or
that a copy exists anywhere but on the server.

## How to do it

1. On the server, as root: `crontab -l` shows whether the hourly dump is
   still scheduled.
2. Run the dump script by hand and read what it prints. A full disk is the
   usual reason a dump stops.
