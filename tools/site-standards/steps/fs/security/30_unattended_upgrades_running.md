---
title: Security updates install by themselves
status: proven
whose_move: rob
check: fs_fact
param: unattended_upgrades_active=active
---
Ubuntu's unattended-upgrades installs security updates without anyone
logging in. If the service is stopped the server falls behind quietly. The
facts key reports what systemd says of the service.

An update that needs a reboot still waits for one; that is its own step,
in Upkeep.

## How to do it

1. On the server: `systemctl status unattended-upgrades` says why it is not
   running.
2. `sudo systemctl enable --now unattended-upgrades` starts it and keeps it
   starting at boot. A new server gets this from the playbook.
