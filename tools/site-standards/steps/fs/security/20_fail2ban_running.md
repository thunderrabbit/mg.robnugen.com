---
title: fail2ban is running
status: proven
whose_move: rob
check: fs_fact
param: fail2ban_active=active
---
fail2ban reads the login logs and bans an address that keeps failing, so a
password-guessing run is cut off after a few tries. Installed but stopped,
it bans nobody. The facts key reports what systemd says of the service.

## How to do it

1. On the server: `systemctl status fail2ban` says why it is not running.
2. `sudo systemctl enable --now fail2ban` starts it and keeps it starting
   at boot. A new server gets this from the playbook.
