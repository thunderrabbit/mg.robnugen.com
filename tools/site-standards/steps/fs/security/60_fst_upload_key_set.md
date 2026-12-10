---
title: The fst site's config sets an upload key
status: proven
whose_move: rob
check: fs_fact
param: fst_upload_credential_set=yes
---
An upload is meant to carry a key that only the sites allowed to upload
know. That can only work if the fst site's production config holds a key
to compare against. The facts key reports yes or no, never the key itself.

Whether the site insists on the key is the next step.

## How to do it

1. Put a long random key in the fst site's production config.
2. Give the same key to every sender of uploads before the site starts
   insisting on it.
