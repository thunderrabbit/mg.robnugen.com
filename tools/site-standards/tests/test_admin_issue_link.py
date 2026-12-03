"""Tests for checks/admin_issue_link.sh: run with
python3 -I -m unittest discover -s tools/site-standards/tests
from the mg checkout. The site and its project numbers are made up."""

import os
import subprocess
import sys
import tempfile
import unittest

HERE_TESTS = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(HERE_TESTS, ".."))
import scan  # noqa: E402

CHECK = os.path.join(HERE_TESTS, "..", "checks", "admin_issue_link.sh")
ISSUES = "https://mg.robnugen.com/issues/create.php?project_id="
PROJECTS = "https://mg.robnugen.com/projects/create.php"
PAGE = "templates/admin/index.tpl.php"


def link(address, words):
    return '<li><a href="%s">%s</a></li>\n' % (address, words)


class AdminIssueLinkTest(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.repo = self.tmp.name
        self.git("init", "-q")

    def git(self, *args):
        subprocess.run(["git", "-C", self.repo, *args], check=True, capture_output=True)

    def page(self, text, path=PAGE, track=True):
        full = os.path.join(self.repo, path)
        os.makedirs(os.path.dirname(full), exist_ok=True)
        with open(full, "w") as handle:
            handle.write("<ul>\n" + text + "</ul>\n")
        if track:
            self.git("add", path)

    def check(self, project):
        env = {name: value for name, value in os.environ.items() if name != "SITE_PROJECT_ID"}
        if project is not None:
            env["SITE_PROJECT_ID"] = project
        done = subprocess.run([CHECK, self.repo], capture_output=True, text=True, env=env)
        return done.returncode, done.stdout.strip()

    def test_the_sites_own_project_passes(self):
        self.page(link(ISSUES + "7", "Add an issue"))
        self.assertEqual(self.check("7"), (0, "the admin page links to " + ISSUES + "7"))

    def test_the_link_may_be_on_the_page_script_instead_of_a_template(self):
        self.page(link(ISSUES + "7", "Add an issue"), path="public/admin/index.php")
        self.assertEqual(self.check("7")[0], 0)

    def test_no_link_is_not_yet_and_names_the_address(self):
        self.page("")
        self.assertEqual(self.check("7"), (1, 'the admin page has no link "Add an issue" to ' + ISSUES + "7"))

    def test_another_projects_form_is_not_yet(self):
        self.page(link(ISSUES + "70", "Add an issue"))
        code, line = self.check("7")
        self.assertEqual(code, 1)
        self.assertIn("this site's project is 7", line)

    def test_the_right_link_beside_another_projects_is_not_yet(self):
        self.page(link(ISSUES + "7", "Add an issue") + link(ISSUES + "8", "Add an issue"))
        self.assertEqual(self.check("7")[0], 1)

    def test_the_link_must_be_called_add_an_issue(self):
        self.page(link(ISSUES + "7", "New ticket"))
        self.assertEqual(self.check("7"), (1, "the link to " + ISSUES + '7 is not called "Add an issue"'))

    def test_an_untracked_page_does_not_count(self):
        self.page(link(ISSUES + "7", "Add an issue"), track=False)
        self.assertEqual(self.check("7")[0], 1)

    def test_no_admin_page_is_not_yet(self):
        self.assertEqual(self.check("7")[0], 1)

    def test_a_site_with_no_project_links_to_the_project_form(self):
        self.page(link(PROJECTS, "Make a project for this site"))
        self.assertEqual(self.check("")[0], 0)

    def test_a_site_with_no_project_and_no_link_is_not_yet(self):
        self.page("")
        self.assertEqual(
            self.check(""), (1, 'the admin page has no link "Make a project for this site" to ' + PROJECTS))

    def test_an_issue_link_on_a_site_with_no_project_is_not_yet(self):
        self.page(link(ISSUES + "7", "Add an issue"))
        self.assertEqual(self.check("")[0], 1)

    def test_a_project_given_later_opens_the_step_again(self):
        self.page(link(PROJECTS, "Make a project for this site"))
        code, line = self.check("7")
        self.assertEqual(code, 1)
        self.assertIn("still offers to make a project", line)

    def test_no_word_from_mg_could_not_tell(self):
        self.page(link(ISSUES + "7", "Add an issue"))
        self.assertEqual(self.check(None)[0], 2)
        self.assertEqual(self.check("seven")[0], 2)


class ProjectFactTest(unittest.TestCase):
    def test_the_scan_hands_checks_the_sites_project_as_text(self):
        env = scan.check_environment({"shortcode": "demo", "project_id": 7}, {})
        self.assertEqual(env["SITE_PROJECT_ID"], "7")

    def test_no_project_is_empty_and_still_set(self):
        for site in ({"shortcode": "demo", "project_id": None}, {"shortcode": "demo"}):
            self.assertEqual(scan.check_environment(site, {})["SITE_PROJECT_ID"], "")


if __name__ == "__main__":
    unittest.main()
