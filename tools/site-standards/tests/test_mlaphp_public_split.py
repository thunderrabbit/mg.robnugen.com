"""Tests for checks/mlaphp_public_split.sh: run with
python3 -I -m unittest discover -s tools/site-standards/tests
from the mg checkout. The site is made up."""

import os
import subprocess
import tempfile
import unittest

HERE_TESTS = os.path.dirname(os.path.abspath(__file__))
CHECK = os.path.join(HERE_TESTS, "..", "checks", "mlaphp_public_split.sh")
PAGE = "<?php\necho 'hello';\n"
NO_DIRECTORY = (1, "no wwwroot/ or public/: the public files are not separated from the rest")


class PublicSplitTest(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.repo = self.tmp.name
        self.git("init", "-q")

    def git(self, *args):
        subprocess.run(["git", "-C", self.repo, *args], check=True, capture_output=True)

    def page(self, path, text=PAGE):
        full = os.path.join(self.repo, path)
        os.makedirs(os.path.dirname(full), exist_ok=True)
        with open(full, "w") as handle:
            handle.write(text)
        self.git("add", path)

    def check(self, served=None):
        env = {name: value for name, value in os.environ.items() if name != "SITE_SERVER_DIRECTORY"}
        if served is not None:
            env["SITE_SERVER_DIRECTORY"] = served
        done = subprocess.run([CHECK, self.repo], capture_output=True, text=True, env=env)
        return done.returncode, done.stdout.strip()

    def test_wwwroot_with_only_public_files_passes(self):
        self.page("wwwroot/index.php")
        self.page("classes/Thing.php")
        self.assertEqual(self.check("example.com/wwwroot"), (0, "wwwroot/ holds only what the web needs"))

    def test_a_template_in_wwwroot_is_not_yet(self):
        self.page("wwwroot/index.php")
        self.page("wwwroot/templates/page.tpl.php")
        self.assertEqual(
            self.check("example.com/wwwroot"),
            (1, "1 non-public file(s) inside wwwroot/, first wwwroot/templates/page.tpl.php"),
        )

    def test_public_passes_when_the_server_serves_it(self):
        self.page("public/index.php")
        self.page("classes/Thing.php")
        self.assertEqual(self.check("example.com/public"), (0, "public/ holds only what the web needs"))

    def test_a_class_in_public_is_not_yet(self):
        self.page("public/index.php")
        self.page("public/classes/Thing.php")
        self.assertEqual(
            self.check("example.com/public"),
            (1, "1 non-public file(s) inside public/, first public/classes/Thing.php"),
        )

    def test_public_passes_when_run_by_hand(self):
        self.page("public/index.php")
        self.assertEqual(self.check(), (0, "public/ holds only what the web needs"))

    def test_public_does_not_count_when_the_server_serves_another_directory(self):
        self.page("public/index.php")
        self.page("index.php")
        self.assertEqual(self.check("example.com"), NO_DIRECTORY)

    def test_wwwroot_wins_over_public(self):
        self.page("wwwroot/Config.php")
        self.page("public/index.php")
        self.assertEqual(self.check("example.com/wwwroot")[0], 1)

    def test_neither_directory_is_not_yet(self):
        self.page("index.php")
        self.assertEqual(self.check("example.com"), NO_DIRECTORY)


if __name__ == "__main__":
    unittest.main()
