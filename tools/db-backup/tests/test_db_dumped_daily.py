"""The check db_dumped_daily against a stand-in for ssh that answers as a
server would.

    python3 -I -m unittest discover -s tools/db-backup/tests
"""
import hashlib
import os
import stat
import subprocess
import tempfile
import unittest

MG = os.path.dirname(os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__)))))
CHECK = os.path.join(MG, "tools", "site-standards", "checks", "db_dumped_daily.sh")
with open(os.path.join(MG, "tools", "db-backup", "backup.sh"), "rb") as source:
    CURRENT = hashlib.sha256(source.read()).hexdigest()
NOW = 1_800_000_000


class DbDumpedDailyTest(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.dir = tmp.name

    def check(self, directory="site.example/wwwroot", **facts):
        answer = {"scripts": 1, "name": "backup-07-site.example.sh", "sha": CURRENT, "newest": NOW - 3 * 3600,
                  "count": 7, "problem": "no", "held": "no", "now": NOW, **facts}
        line = "backups-answer: " + " ".join(f"{name}={value}" for name, value in answer.items())
        ssh = os.path.join(self.dir, "ssh")
        with open(ssh, "w", encoding="utf-8") as handle:
            handle.write(f"#!/usr/bin/env bash\necho '{line}'\n")
        os.chmod(ssh, os.stat(ssh).st_mode | stat.S_IXUSR)
        environment = {"PATH": os.environ["PATH"], "HOME": self.dir, "SCAN_SSH": ssh,
                       "SITE_SERVER_SSH_ALIAS": "dh", "SITE_SERVER_DIRECTORY": directory}
        done = subprocess.run(["bash", CHECK, self.dir], env=environment, capture_output=True, text=True,
                              stdin=subprocess.DEVNULL, timeout=30)
        return done.returncode, done.stdout.strip()

    def test_done_with_a_fresh_dump_and_no_more_than_are_kept(self):
        self.assertEqual((0, "dumped 3 hours ago; 7 kept of 7"), self.check())

    def test_not_yet_with_no_script(self):
        code, line = self.check(scripts=0, name="-", sha="-", count=0, newest=0)
        self.assertEqual(1, code)
        self.assertIn("run tools/db-backup/install.sh", line)

    def test_not_yet_with_two_scripts(self):
        self.assertEqual(1, self.check(scripts=2, sha="-")[0])

    def test_not_yet_when_the_servers_script_is_an_older_one(self):
        code, line = self.check(sha="d" * 64)
        self.assertEqual(1, code)
        self.assertIn("not the current one", line)

    def test_not_yet_when_the_newest_dump_is_old(self):
        self.assertEqual((1, "the newest dump is 26 hours old"), self.check(newest=NOW - 26 * 3600))
        self.assertEqual(0, self.check(newest=NOW - 26 * 3600 + 1)[0])

    def test_not_yet_when_more_are_kept_than_the_name_says(self):
        self.assertEqual((1, "8 dumps are kept where 7 should be"), self.check(count=8))

    def test_not_yet_while_pruning_is_held_or_the_last_run_failed(self):
        self.assertIn("a person must look", self.check(held="yes", count=12)[1])
        self.assertIn("last-problem", self.check(problem="yes")[1])

    def test_not_yet_before_the_first_dump(self):
        self.assertEqual(1, self.check(count=0, newest=0)[0])

    def test_could_not_tell_for_a_server_that_is_not_dreamhost(self):
        self.assertEqual(2, self.check(directory="/var/www/site/current")[0])


if __name__ == "__main__":
    unittest.main()
