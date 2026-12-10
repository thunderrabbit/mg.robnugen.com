---
title: No reboot is pending
status: proven
whose_move: rob
check: fs_fact
param: reboot_required=no
---
Ubuntu installs security updates by itself, but a new kernel or a patched
system library only takes effect after a reboot. Until then the server
runs the old code while looking up to date. Ubuntu leaves the file
`/var/run/reboot-required` when it is waiting for one, and the facts key
reports whether that file is there as `reboot_required`.

When to reboot is Rob's call: uploads and image requests fail while the
server is down.

## How to do it

1. See what is waiting: `cat /var/run/reboot-required.pkgs` on the server.
2. Pick a quiet time and reboot the server.
3. Check that the sites answer again. The next facts sweep then says
   `reboot_required: no`.
