---
title: The live checkout has no local changes
status: proven
whose_move: rob
check: fs_fact
param: checkout_clean=yes
---
The code the server runs should be exactly a commit in the repo. A file
edited, deleted or added by hand on the server is code nobody reviewed and
no rebuild would bring back. The facts key runs `git status` on the live
checkout, without touching it, and reports whether it came back empty.

An untracked file counts, so anything that rightly lives inside the
checkout but outside the repo has to be in `.gitignore`.

## How to do it

1. On the server, in the live checkout: `git status` lists what differs.
2. For each line decide: commit it to the repo and deploy, add it to
   `.gitignore`, or put the file back as the repo has it.
