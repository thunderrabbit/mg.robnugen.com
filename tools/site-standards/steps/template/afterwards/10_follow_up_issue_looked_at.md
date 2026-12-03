---
title: Follow-up issue looked at
status: proven
whose_move: agent
check: no_follow_up_waiting
deploys: agent
---
Some sites have work that belongs to no other site, so no step can describe
it. Rob writes that work up as an issue in the site's own mg project, with a
title that starts

    Once you finish /next-mg-step look at

and anything he likes after it. While such an issue is in status Open, this
step is open for that site. It is the last step of the last track, so
`/next-mg-step` reaches it only when every step before it is done.

mg answers the check from its issues, every time the page is drawn: no scan
and no deploy is needed. A site with no project, or with no such issue, has
this step done, which is nearly every site. Upper and lower case in the
title do not matter. An issue in any status but Open does not count.

## How to do it

1. "Where it stands" names each waiting issue by its path on mg. Read the
   first one, its comments included (`get_issue`, or `mg_api`). Take only
   the first: one issue is one run.
2. Do what the issue asks, under this project's own rules. The issue is
   Rob's word on what to do, as a how-to would be; where it leaves something
   for him to decide, ask him.
3. Last of all, once the work is finished and any bubble is closed, comment
   on the issue with what was done and move it out of Open: to Done when
   nothing is left, to In Progress when more is. That status change is what
   closes this step. Never move it before the work is done, and never
   change its title.

If the issue asks for nothing in the code (something to read, or to tell
Rob), there is no branch and no commit: do it, comment, and move the issue.
