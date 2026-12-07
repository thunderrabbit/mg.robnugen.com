"""Tests for checks/mlaphp_superglobals_via_request.sh: run with
python3 -I -m unittest discover -s tools/site-standards/tests
from the mg checkout. The site is made up."""

import os
import subprocess
import tempfile
import unittest

HERE_TESTS = os.path.dirname(os.path.abspath(__file__))
CHECK = os.path.join(HERE_TESTS, "..", "checks", "mlaphp_superglobals_via_request.sh")
PREPEND = "include_once $matches[1] . '/prepend.php';\n"
PASSES = (0, "superglobals are read through \\Mlaphp\\Request")


def not_yet(count, first):
    return (1, f"{count} superglobal read(s) outside \\Mlaphp\\Request, first {first}")


class SuperglobalsViaRequestTest(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.repo = self.tmp.name
        subprocess.run(["git", "-C", self.repo, "init", "-q"], check=True, capture_output=True)

    def page(self, path, text):
        full = os.path.join(self.repo, path)
        os.makedirs(os.path.dirname(full), exist_ok=True)
        with open(full, "w") as handle:
            handle.write("<?php\n" + text)
        subprocess.run(["git", "-C", self.repo, "add", path], check=True, capture_output=True)

    def check(self):
        done = subprocess.run([CHECK, self.repo], capture_output=True, text=True)
        return done.returncode, done.stdout.strip()

    def test_reads_through_the_request_pass(self):
        self.page("wwwroot/index.php", PREPEND + "$id = $mla_request->get['id'] ?? null;\n")
        self.assertEqual(self.check(), PASSES)

    def test_a_read_below_the_prepend_include_is_counted(self):
        self.page("wwwroot/index.php", PREPEND + "$id = $_GET['id'] ?? null;\n$name = $_POST['name'];\n")
        self.assertEqual(self.check(), not_yet(2, "wwwroot/index.php:3"))

    def test_a_read_above_the_prepend_include_is_not_counted(self):
        self.page(
            "wwwroot/api.php",
            "if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {\n    exit;\n}\n" + PREPEND,
        )
        self.assertEqual(self.check(), PASSES)

    def test_only_the_reads_above_the_include_are_let_through(self):
        self.page(
            "wwwroot/api.php",
            "if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {\n    exit;\n}\n"
            + PREPEND
            + "$key = $_SERVER['HTTP_X_KEY'];\n",
        )
        self.assertEqual(self.check(), not_yet(1, "wwwroot/api.php:6"))

    def test_a_file_that_never_includes_prepend_has_every_read_counted(self):
        self.page("classes/Reader.php", "$host = $_SERVER['HTTP_HOST'];\n")
        self.page("wwwroot/hook.php", "$sig = $_SERVER['HTTP_SIGNATURE'];\n")
        self.assertEqual(self.check(), not_yet(2, "classes/Reader.php:2"))

    def test_one_files_include_does_not_excuse_the_next_file(self):
        self.page("wwwroot/a.php", PREPEND)
        self.page("wwwroot/b.php", "$x = $_GET['x'];\n" + PREPEND)
        self.page("wwwroot/c.php", "$x = $_GET['x'];\n")
        self.assertEqual(self.check(), not_yet(1, "wwwroot/c.php:2"))

    def test_filter_input_is_counted(self):
        self.page("wwwroot/index.php", PREPEND + "$id = filter_input(INPUT_GET, 'id');\n")
        self.assertEqual(self.check(), not_yet(1, "wwwroot/index.php:3"))

    def test_a_method_of_that_name_is_not(self):
        self.page("wwwroot/index.php", PREPEND + "$id = $form->filter_input('id');\n")
        self.assertEqual(self.check(), PASSES)

    def test_comments_and_longer_names_are_not_counted(self):
        self.page(
            "wwwroot/index.php",
            PREPEND + "// $_GET is gone\n/**\n * $_POST too\n */\n$_GETTER = 1;\n",
        )
        self.assertEqual(self.check(), PASSES)

    def test_tests_vendor_and_the_request_class_are_left_out(self):
        self.page("Tests/Unit/ATest.php", "$_SERVER['REMOTE_ADDR'] = '203.0.113.7';\n")
        self.page("vendor/pkg/a.php", "$x = $_GET['x'];\n")
        self.page("classes/Mlaphp/Request.php", "$this->get = $_GET;\n")
        self.assertEqual(self.check(), PASSES)


if __name__ == "__main__":
    unittest.main()
