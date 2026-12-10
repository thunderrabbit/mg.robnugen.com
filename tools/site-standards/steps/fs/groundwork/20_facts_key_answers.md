---
title: The server answers through a read-only facts key
status: proven
whose_move: rob
check: fs_facts_key
---
mg reads everything it checks on the server through one ssh key that can do
nothing else. The key's `authorized_keys` line forces a single read-only
script, with no pty and no forwarding, for a user whose password is locked.
(The user still needs a login shell: sshd runs a forced command through
it, so `nologin` would block the key too.) A sudoers rule lets that
user run exactly one root-owned facts script, and the script prints yes/no
answers, counts and versions only, never a secret's value. Database facts
come through a MySQL user with SELECT on only what the checks need. Every
other step in this standard reads its answer from this script, so nothing
else can be checked until it answers.

Installing the key is the first change to the server. A private Ansible
playbook makes it true, one small task at a time, each with its own tag.
Rob reads each task, sees its `--check --diff` against the server, and runs
it himself.

The check is mg's own. `tools/ec2-sweep/sweep_fs.sh` asks the `<alias>_facts`
host and stores each answer; the step passes while the newest stored answer
is well formed and no more than five minutes old, because an old answer
says nothing about the server now. The sweep runs every two minutes while
FS checks are still being added. Once they run smoothly it goes back to
once a day, and the limit to two days.

## How to do it

1. Write `fs-deets.sh`, a copy of `tools/ec2-sweep/deets.sh` with the FS
   facts added (deets.sh itself stays as it is), and show Rob what it
   prints before it goes on the server. It becomes the key's forced
   command, so the sweep's requests get the same answers deets.sh gives.
2. Write the playbook's tasks one at a time: the user, its locked password,
   the key, the script, the sudoers rule, the SELECT-only MySQL user and
   its client config. Rob checks and runs each one.
3. Add the `<alias>_facts` host to the ssh config on Lemur 13, run the sweep
   and the check, and confirm the reply holds no secret.
