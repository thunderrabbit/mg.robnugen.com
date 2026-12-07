---
title: The box is reachable over ssh
status: proven
whose_move: rob
check: dh_ssh_login
---
The server is entered here, with its hostname linked to the site, and an
EC2 sweep has logged into it over ssh at least once. The first successful
sweep records the day. Until then nobody, person or AI, can look at what the
box is running or install the read-only facts key.

On a new box this is the only check of how it was launched. The playbook
brings the box up and does the groundwork (packages, Tailscale, the ssh
key); mg doesn't check each of those tasks. It only asks whether the box
answers.

## How to do it

1. Make sure the ssh alias works from Lemur 13. A new box is reached over
   Tailscale, which the playbook installs and Rob logs in.
2. Enter the server and its hostname, and link the site:
   `tools/site-standards/site.sh ec2-server-add --alias=<alias>`, then
   `ec2-domain-add` and `site-link`.
3. Run `tools/ec2-sweep/sweep.sh`. Its first success proves the login.
