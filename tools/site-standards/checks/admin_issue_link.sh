#!/usr/bin/env bash
# memo: commit
# admin_issue_link REPO: the site's admin page links to mg's form for a new
# issue in the site's own project.
#
# mg says which project is the site's (SITE_PROJECT_ID, empty for none). Done
# when a tracked admin page (admin/index.php or admin/index.tpl.php, wherever
# the site keeps them) holds the link "Add an issue" to
#   https://mg.robnugen.com/issues/create.php?project_id=<that project>
# or, for a site with no project, "Make a project for this site" to
#   https://mg.robnugen.com/projects/create.php
# A link to any other project's form fails, so does the wrong one of the two:
# giving a site a project opens the step again. Only tracked files are read.
set -uo pipefail
. "$(dirname "${BASH_SOURCE[0]}")/../lib.sh"
need_repo "${1:-}"

[ -n "${SITE_PROJECT_ID+set}" ] || unknown "SITE_PROJECT_ID is not set, so there is no telling which project is this site's"
project="$SITE_PROJECT_ID"
[[ "$project" =~ ^[0-9]*$ ]] || unknown "SITE_PROJECT_ID is not a project number"

mg='https://mg\.robnugen\.com'
mapfile -t pages < <(git -C "$REPO" ls-files 2>/dev/null | grep -E '(^|/)admin/index(\.tpl)?\.php$')
[ "${#pages[@]}" -gt 0 ] || not_yet "no tracked admin/index.php or admin/index.tpl.php to put the link on"

# has PATTERN: whether any admin page has a line matching the extended regex.
has() { (cd "$REPO" && grep -Eqs -- "$1" "${pages[@]}"); }

if [ -z "$project" ]; then
  wanted='https://mg.robnugen.com/projects/create.php'
  has "$mg/issues/create\.php" \
    && not_yet "the admin page links to an issue form, but mg has no project for this site: link \"Make a project for this site\" to $wanted"
  has "href=[\"']$mg/projects/create\.php[\"']" \
    || not_yet "the admin page has no link \"Make a project for this site\" to $wanted"
  has 'Make a project for this site' \
    || not_yet "the link to $wanted is not called \"Make a project for this site\""
  pass "the admin page links to $wanted; mg has no project for this site yet"
fi

wanted="https://mg.robnugen.com/issues/create.php?project_id=$project"
other="$(cd "$REPO" && grep -Eohs -- "$mg/issues/create\.php\?project_id=[0-9]+" "${pages[@]}" \
  | grep -v -- "project_id=$project\$" | head -1)"
[ -z "$other" ] || not_yet "the admin page links to $other, and this site's project is $project: link to $wanted"
has "$mg/projects/create\.php" \
  && not_yet "the admin page still offers to make a project, and this site has project $project: link \"Add an issue\" to $wanted"
has "href=[\"']$mg/issues/create\.php\?project_id=$project[\"']" \
  || not_yet "the admin page has no link \"Add an issue\" to $wanted"
has 'Add an issue' || not_yet "the link to $wanted is not called \"Add an issue\""
pass "the admin page links to $wanted"
