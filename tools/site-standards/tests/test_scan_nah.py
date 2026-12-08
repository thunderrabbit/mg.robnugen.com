"""Tests for the NAh steps in scan.py's scan_site: run with
python3 -I -m unittest discover -s tools/site-standards/tests
from the mg checkout.

A site's NAh steps come from mg with the site list. A throwaway checks
directory holds scripts that count how often they run, so "not checked" is
observed, not assumed. Site names are made up."""

import contextlib
import io
import os
import stat
import subprocess
import sys
import tempfile
import unittest

HERE_TESTS = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(HERE_TESTS, ".."))
import scan  # noqa: E402

GIT = ["git", "-c", "user.name=t", "-c", "user.email=t@example.invalid"]


def write(path, text, executable=False):
    with open(path, "w", encoding="utf-8") as handle:
        handle.write(text)
    if executable:
        os.chmod(path, os.stat(path).st_mode | stat.S_IXUSR)


class NahStepsTest(unittest.TestCase):
    """nah_steps() reads the list mg sends and nothing else."""

    def test_reads_each_step_with_its_issue(self):
        site = {"nah": [{"step": "alpha", "issue_id": 12}, {"step": "beta", "issue_id": 15}]}
        self.assertEqual(scan.nah_steps(site), {"alpha": 12, "beta": 15})

    def test_a_site_list_without_the_key_is_no_steps(self):
        self.assertEqual(scan.nah_steps({"shortcode": "demo"}), {})
        self.assertEqual(scan.nah_steps({"nah": None}), {})

    def test_anything_not_shaped_like_an_entry_is_left_out(self):
        site = {"nah": ["alpha", {"step": "beta"}, {"step": "gamma", "issue_id": "12; rm"},
                        {"step": 7, "issue_id": 7}, {"step": "delta", "issue_id": True},
                        {"step": "omega", "issue_id": 21}]}
        self.assertEqual(scan.nah_steps(site), {"omega": 21})
        self.assertEqual(scan.nah_steps({"nah": {"alpha": 12}}), {})

    def test_the_first_issue_given_for_a_step_is_kept(self):
        site = {"nah": [{"step": "alpha", "issue_id": 12}, {"step": "alpha", "issue_id": 19}]}
        self.assertEqual(scan.nah_steps(site), {"alpha": 12})


class ScanNahTest(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        root = tmp.name
        self.count = os.path.join(root, "count")
        self.here = os.path.join(root, "here")
        os.makedirs(os.path.join(self.here, "checks"))
        write(os.path.join(self.here, "lib.sh"), "# lib\n")
        self.work = os.path.join(root, "work")
        self.repo = os.path.join(self.work, "demo")
        os.makedirs(self.repo)
        subprocess.run([*GIT, "init", "-q", self.repo], check=True)
        subprocess.run([*GIT, "-C", self.repo, "commit", "-q", "--allow-empty", "-m", "first"], check=True)
        ssh = os.path.join(root, "fake-ssh.sh")
        write(ssh, f"#!/usr/bin/env bash\ngit -C '{self.repo}' rev-parse HEAD\n", executable=True)
        self.patches = {"SCAN_SSH": ssh, "XDG_STATE_HOME": os.path.join(root, "state"), "COUNT_FILE": self.count}
        saved = {name: os.environ.get(name) for name in self.patches}
        os.environ.update(self.patches)
        self.addCleanup(self.restore, saved)
        saved_here = scan.HERE
        scan.HERE = self.here
        self.addCleanup(setattr, scan, "HERE", saved_here)
        self.site = {"shortcode": "demo", "checkout_path": "demo", "standard": "std",
                     "server": {"ssh_alias": "demo", "directory": "demo"}}

    @staticmethod
    def restore(saved):
        for name, value in saved.items():
            if value is None:
                os.environ.pop(name, None)
            else:
                os.environ[name] = value

    def check(self, name, exit_code=0, memo_header=False):
        write(os.path.join(self.here, "checks", name + ".sh"),
              "#!/usr/bin/env bash\n" + ("# memo: commit\n" if memo_header else "")
              + f"echo {name} >> \"$COUNT_FILE\"\necho \"{name} said {exit_code}\"\nexit {exit_code}\n",
              executable=True)
        return {f"std/track/10_{name}.md": f"---\ncheck: {name}\n---\n"}

    def ran(self):
        try:
            with open(self.count, encoding="utf-8") as handle:
                return handle.read().split()
        except FileNotFoundError:
            return []

    def scan(self, files, tool_id=None):
        err = io.StringIO()
        with contextlib.redirect_stderr(err):
            result = scan.scan_site(self.site, files, self.work, dict(os.environ), tool_id=tool_id)
        return result, err.getvalue()

    def test_a_failing_step_marked_nah_is_printed_as_passed_and_not_run(self):
        files = {**self.check("alpha", exit_code=1), **self.check("beta", exit_code=1)}
        self.site["nah"] = [{"step": "alpha", "issue_id": 12}]
        result, said = self.scan(files)
        self.assertEqual(self.ran(), ["beta"])
        self.assertIn("  demo: pass alpha: (NAh, issue #12; not checked)\n", said)
        self.assertIn("  demo: FAIL beta: (beta said 1)\n", said)

    def test_mg_is_sent_no_result_for_a_nah_step(self):
        files = {**self.check("alpha", exit_code=1), **self.check("beta")}
        self.site["nah"] = [{"step": "alpha", "issue_id": 12}]
        result, _ = self.scan(files)
        self.assertEqual(result["results"], [{"step": "beta", "outcome": "pass", "detail": "beta said 0"}])
        self.assertIsNone(result["skipped_reason"])

    def test_a_nah_issue_for_a_step_with_no_check_here_prints_nothing(self):
        files = self.check("alpha")
        self.site["nah"] = [{"step": "answered_by_mg", "issue_id": 12}]
        _, said = self.scan(files)
        self.assertNotIn("NAh", said)
        self.assertEqual(self.ran(), ["alpha"])

    def test_without_a_nah_list_every_check_runs(self):
        files = {**self.check("alpha", exit_code=1), **self.check("beta")}
        result, said = self.scan(files)
        self.assertEqual(sorted(self.ran()), ["alpha", "beta"])
        self.assertEqual(len(result["results"]), 2)
        self.assertNotIn("NAh", said)

    def test_a_remembered_answer_does_not_outlive_the_nah_issue(self):
        files = self.check("alpha", exit_code=1, memo_header=True)
        self.site["nah"] = [{"step": "alpha", "issue_id": 12}]
        self.scan(files, tool_id="tools-1")
        self.assertEqual(self.ran(), [])
        del self.site["nah"]
        result, _ = self.scan(files, tool_id="tools-1")
        self.assertEqual(self.ran(), ["alpha"])
        self.assertEqual(result["results"], [{"step": "alpha", "outcome": "fail", "detail": "alpha said 1"}])


if __name__ == "__main__":
    unittest.main()
