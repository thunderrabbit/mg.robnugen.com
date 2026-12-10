---
title: Logs were rotated in the last two days
status: proven
whose_move: rob
check: fs_fact_age
param: logrotate_last_run_at<2d
---
logrotate runs from a daily systemd timer. A last run that succeeded
months ago is no comfort, so this step looks at when it last finished,
compared with when the server answered: one missed day is forgiven, a
second is not.

Straight after a reboot systemd has no last run to report, and the step
says it could not tell until the timer next fires.

## How to do it

1. On the server: `systemctl list-timers logrotate.timer` shows when it
   last ran and when it will next.
2. If the timer is off: `sudo systemctl enable --now logrotate.timer`.
