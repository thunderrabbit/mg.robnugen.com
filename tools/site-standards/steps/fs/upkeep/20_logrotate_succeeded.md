---
title: The last log rotation succeeded
status: proven
whose_move: rob
check: fs_fact
param: logrotate_last_result=success
---
logrotate compresses old logs and deletes the oldest, so logs cannot fill
the disk. One bad rule makes the whole run fail, and then nothing rotates.
The facts key reports how systemd says the last run ended.

systemd remembers only the last run, so this says nothing about the runs
before it.

## How to do it

1. On the server: `journalctl -u logrotate.service -n 50` names the rule
   that failed.
2. Fix that rule under `/etc/logrotate.d/`, then test it without changing
   anything: `sudo logrotate -d /etc/logrotate.conf`.
3. `sudo systemctl start logrotate.service` runs it now; the next facts
   sweep shows the result.
