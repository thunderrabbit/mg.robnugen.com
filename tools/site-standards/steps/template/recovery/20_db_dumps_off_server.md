---
title: A copy of the dumps is out of the site's reach
status: idea
whose_move: agent
check: db_dumps_off_server
deploys: agent
---
The step before this one keeps the dumps in the site user's own home. On
DreamHost shared hosting a site's PHP runs as that user, so an attack that
gets code running in the site, or anything with the site's ssh login, can
delete the dumps along with the database. Losing the DreamHost account
loses both as well.

This step is an idea: nothing is built, and its check always answers
"could not tell". Two ways were looked at on 2026-11-30.

- **A vault user.** A DreamHost user with no website fetches each site's
  newest dump every day, through a key that can do only that, and does its
  own keeping and pruning. The site's user cannot touch the vault's files,
  and the vault holds no database password. It does not cover losing the
  whole DreamHost account.
- **Lemur 13 pulls.** Out of DreamHost altogether, but a laptop is not on
  every day, and the agents most likely to write careless code run there
  as Rob. It fits best as a later level that pulls from the vault.

Before doing this step for any site, design it with Rob.
