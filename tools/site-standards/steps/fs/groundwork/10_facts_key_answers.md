---
title: The server answers through a read-only facts key
status: idea
whose_move: rob
check: fs_facts_key
---
mg reads everything it checks on the server through one ssh key that can do
nothing else. The key's `authorized_keys` line forces a single read-only
script, run as a user with no shell of its own. A sudoers rule lets that
user run exactly one root-owned facts script, and the script prints yes/no
answers, counts and versions only, never a secret's value. Database facts
come through a MySQL user with SELECT on only what the checks need. Every
other step in this standard reads its answer from this script, so nothing
else can be checked until it answers.

Installing the key is the first change to the server, so it is Rob's, and
it is done by hand, watched, one piece at a time. The check is not written
yet: it would ask the `<alias>_facts` host for its answer and pass when a
well-formed reply comes back.

## How to do it

1. Write the facts script, either as a second script behind the same forced
   command as `tools/ec2-sweep/deets.sh` or as deets.sh extended, and show
   Rob what it prints before it goes on the server.
2. On Rob's go, create the user, the key, the sudoers rule and the
   SELECT-only MySQL user on the server, and add the `<alias>_facts` host to
   the ssh config on Lemur 13.
3. Run the sweep and the check, and confirm the reply holds no secret.
