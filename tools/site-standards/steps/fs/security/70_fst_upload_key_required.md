---
title: The fst site requires the upload key
status: proven
whose_move: rob
check: fs_fact
param: fst_upload_credential_required=yes
---
A key in the config protects nothing while the fst site still accepts an
upload without one. This step passes when the production config tells the
site to require the key. The facts key reports yes or no.

It reads the config only. That the upload code really compares what it is
sent against the key is a check of the code, not of the server, and is not
covered here.

## How to do it

1. List every sender of uploads and what each sends today. One that sends
   no key, or the wrong one, stops working the moment the key is required.
2. When every sender sends the real key, turn the requirement on in the
   fst site's production config.
3. Upload once from each sender to see it still works.
