---
title: Add a link from admin page to make new issues for this project
status: proven
whose_move: agent
check: admin_issue_link
deploys: agent
---
A site's issues are kept on mg, in the site's own project. Its admin page is
where the admin already is when something needs writing down, so the page
links straight to mg's form for a new issue in that project. First done on
mg itself.

The site does not look anything up. mg knows which project is the site's,
and the link is written into the admin page with that project's number in
it. The check is told the number by mg and reads tracked files only: a
tracked `admin/index.php` or `admin/index.tpl.php` must hold the link.

## Which link

Run `tools/site-standards/next-step.sh` (or read what `/next-mg-step` already
printed): the check's line names the one address this site must link to.

- **The site has a project on mg:** a link called `Add an issue` to
  `https://mg.robnugen.com/issues/create.php?project_id=<number>`.
- **The site has no project on mg:** a link called
  `Make a project for this site` to
  `https://mg.robnugen.com/projects/create.php`.

Never guess the number, and never copy it from another site. Never run
`site-set` to give the site a project: that is Rob's. Once he makes one and
enters it, this step opens again and the link is changed to the first kind.

## How to do it

1. Find the admin page's template (`templates/admin/index.tpl.php` on most
   sites) and add the one link beside the page's other links, in the page's
   own markup. Write the address in full and in one piece, inside
   `href="..."`, so the check can find it.
2. Only one of the two links, and only one project number. Remove the other
   kind if it is there.
3. The page is already for admins only. If it is not, stop and say so.
4. Run the site's gates, then this step's check.

This is one commit on a branch, not a bubble.

Live check once Rob has deployed: open `/admin/`, press the link, and land on
mg's form (after logging in to mg) with the right project named.
