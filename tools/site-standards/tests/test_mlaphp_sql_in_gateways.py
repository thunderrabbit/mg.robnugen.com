"""Tests for checks/mlaphp_sql_in_gateways.sh: run with
python3 -I -m unittest discover -s tools/site-standards/tests
from the mg checkout. The site is made up."""

import os
import subprocess
import tempfile
import unittest

HERE_TESTS = os.path.dirname(os.path.abspath(__file__))
CHECK = os.path.join(HERE_TESTS, "..", "checks", "mlaphp_sql_in_gateways.sh")
QUERY = "<?php\n$stmt = $pdo->prepare('SELECT 1');\n"
CALM = "<?php\n$rows = $gateway->findAll();\n"
PASSES = (0, "no page script runs a query itself")
NO_DIRECTORY = (1, "no wwwroot/ or public/ directory; the public-files step comes first")


class SqlInGatewaysTest(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.repo = self.tmp.name
        self.git("init", "-q")

    def git(self, *args):
        subprocess.run(["git", "-C", self.repo, *args], check=True, capture_output=True)

    def page(self, path, text):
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

    def test_wwwroot_with_no_query_passes(self):
        self.page("wwwroot/index.php", CALM)
        self.page("classes/Gateway.php", QUERY)
        self.assertEqual(self.check("example.com/wwwroot"), PASSES)

    def test_a_query_in_wwwroot_is_not_yet(self):
        self.page("wwwroot/list/index.php", QUERY)
        self.assertEqual(
            self.check("example.com/wwwroot"),
            (1, "1 query call(s) in 1 page script(s), first wwwroot/list/index.php:2"),
        )

    def test_public_is_read_when_the_server_serves_it(self):
        self.page("public/index.php", CALM)
        self.page("classes/Gateway.php", QUERY)
        self.assertEqual(self.check("example.com/public"), PASSES)

    def test_a_query_in_public_is_not_yet(self):
        self.page("public/index.php", CALM)
        self.page("public/list/index.php", QUERY)
        self.assertEqual(
            self.check("example.com/public"),
            (1, "1 query call(s) in 1 page script(s), first public/list/index.php:2"),
        )

    def test_public_is_read_when_run_by_hand(self):
        self.page("public/index.php", CALM)
        self.assertEqual(self.check(), PASSES)

    def test_public_does_not_count_when_the_server_serves_another_directory(self):
        self.page("public/index.php", CALM)
        self.page("index.php", QUERY)
        self.assertEqual(self.check("example.com"), NO_DIRECTORY)

    def test_wwwroot_wins_over_public(self):
        self.page("wwwroot/index.php", QUERY)
        self.page("public/index.php", CALM)
        self.assertEqual(self.check("example.com/wwwroot")[0], 1)

    def test_neither_directory_is_not_yet(self):
        self.page("index.php", CALM)
        self.assertEqual(self.check("example.com"), NO_DIRECTORY)


if __name__ == "__main__":
    unittest.main()
