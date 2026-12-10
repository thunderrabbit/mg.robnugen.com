---
title: The instance metadata service requires a token
status: proven
whose_move: rob
check: fs_fact
param: imdsv2_required=yes
---
Every EC2 instance can ask a local address for its own details, among them
the temporary AWS credentials of its role. The old way (IMDSv1) answers any
plain request, so a bug that makes the server fetch a URL of an attacker's
choosing can hand those credentials over. IMDSv2 answers only a request
that carries a token fetched first, which such a bug cannot do.

The facts key asks without a token: refused means tokens are required.

## How to do it

1. In the AWS console, on the instance: Actions, Instance settings, Modify
   instance metadata options, and set IMDSv2 to Required. Or:
   `aws ec2 modify-instance-metadata-options --instance-id <id> --http-tokens required`.
2. Check that anything on the server that uses the AWS role still works; an
   old SDK that only speaks IMDSv1 would lose its credentials.
