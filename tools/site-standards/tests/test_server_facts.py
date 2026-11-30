"""Tests for server_facts.py: run with
python3 -I -B -m unittest discover -s tools/site-standards/tests
"""
import json
import os
import stat
import sys
import tempfile
import unittest

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(HERE, ".."))
import server_facts  # noqa: E402

SHA_A = "a" * 40
SHA_B = "b" * 40


def fake_ssh(directory, facts_line, git_out="", git_code=0):
    """A stand-in for ssh: <alias>_facts prints facts_line, any other host prints git_out."""
    path = os.path.join(directory, "ssh")
    out = os.path.join(directory, "git-out")
    with open(out, "w", encoding="utf-8") as handle:
        handle.write(git_out)
    with open(path, "w", encoding="utf-8") as handle:
        handle.write("#!/usr/bin/env bash\n"
                     "for a in \"$@\"; do case \"$a\" in -*) ;; *) host=\"$a\"; break;; esac; done\n"
                     f"case \"$host\" in *_facts) printf '%s\\n' {json.dumps(facts_line)}; "
                     "echo 'PTY allocation request failed' >&2;; "
                     f"*) cat {out}; exit {git_code};; esac\n")
    os.chmod(path, os.stat(path).st_mode | stat.S_IXUSR)
    return path


def document(directory, **record):
    base = {"domain": "scan.invalid", "directory": directory, "head_commit": SHA_A,
            "head_branch": "main", "reflog": [{"commit": SHA_A, "unix": 200}, {"commit": SHA_B, "unix": 100}]}
    base.update(record)
    return json.dumps({"domains": [base]})


class ServerFactsTest(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.dir = tmp.name
        self.saved = os.environ.get("SCAN_SSH")
        self.addCleanup(self.restore)

    def restore(self):
        if self.saved is None:
            os.environ.pop("SCAN_SSH", None)
        else:
            os.environ["SCAN_SSH"] = self.saved

    def ssh(self, facts_line, git_out="", git_code=0):
        os.environ["SCAN_SSH"] = fake_ssh(self.dir, facts_line, git_out, git_code)

    def test_ec2_head_and_branch_come_from_the_facts_host(self):
        self.ssh(document("/var/www/site/current"))
        self.assertEqual((SHA_A, "main"), server_facts.head_and_branch("box", "/var/www/site/current"))

    def test_ec2_reflog_comes_from_the_facts_host_newest_first(self):
        self.ssh(document("/var/www/site/current"))
        self.assertEqual([(SHA_A, 200), (SHA_B, 100)], server_facts.reflog("box", "/var/www/site/current"))

    def test_facts_host_without_a_document_falls_back_to_git(self):
        self.ssh("not json", git_out=SHA_B + "\ndev\n")
        self.assertEqual((SHA_B, "dev"), server_facts.head_and_branch("box", "/var/www/site/current"))

    def test_relative_directory_never_asks_the_facts_host(self):
        self.ssh(document("site"), git_out=SHA_B + "\n")
        self.assertEqual((SHA_B, None), server_facts.head_and_branch("dh", "site"))

    def test_a_checkout_with_no_commit_says_so(self):
        self.ssh(document("/var/www/site/current", head_commit=None, head_branch=None))
        with self.assertRaises(server_facts.NoAnswer):
            server_facts.head_and_branch("box", "/var/www/site/current")

    def test_a_malformed_reflog_is_refused(self):
        self.ssh(document("/var/www/site/current", reflog=[{"commit": "nope", "unix": 1}]))
        with self.assertRaises(server_facts.NoAnswer):
            server_facts.reflog("box", "/var/www/site/current")

    def test_git_reflog_fallback_parses_lines(self):
        self.ssh("", git_out=f"{SHA_A} HEAD@{{300}}\n{SHA_B} HEAD@{{250}}\n")
        self.assertEqual([(SHA_A, 300), (SHA_B, 250)], server_facts.reflog("dh", "site"))

    def test_bad_names_are_refused(self):
        self.ssh("")
        with self.assertRaises(server_facts.NoAnswer):
            server_facts.head_and_branch("box; rm", "site")
        with self.assertRaises(server_facts.NoAnswer):
            server_facts.head_and_branch("box", "../site")

    def test_config_says_which_files_are_there(self):
        self.ssh("", git_out="yes\nno\nyes\n")
        self.assertEqual({"site_config": True, "legacy": False, "kept": True},
                         server_facts.config("dh", "site.example/wwwroot", "classes/Config/Config.php"))

    def test_config_asks_with_test_and_never_reads_a_file(self):
        log = os.path.join(self.dir, "asked")
        path = os.path.join(self.dir, "ssh-logging")
        with open(path, "w", encoding="utf-8") as handle:
            handle.write(f"#!/usr/bin/env bash\nprintf '%s\\n' \"$2\" > {log}\nprintf 'no\\nyes\\nno\\n'\n")
        os.chmod(path, os.stat(path).st_mode | stat.S_IXUSR)
        os.environ["SCAN_SSH"] = path
        server_facts.config("dh", "site.example", "classes/Config.php")
        with open(log, encoding="utf-8") as handle:
            asked = handle.read()
        self.assertIn('has "$root"/site_config.php; has "$root"/classes/Config.php;', asked)
        self.assertIn('"$HOME/$(basename "$root").Config.php.old"', asked)
        self.assertIn('"$HOME"/Config.php.old', asked)
        for reader in ("cat ", "php ", "grep", "head ", "less", "source "):
            self.assertNotIn(reader, asked)

    def test_config_is_for_dreamhost_only(self):
        self.ssh("", git_out="yes\nno\nno\n")
        with self.assertRaisesRegex(server_facts.NoAnswer, "not a DreamHost one"):
            server_facts.config("box", "/var/www/site", "classes/Config/Config.php")

    def test_config_refuses_a_legacy_path_that_leaves_the_checkout(self):
        self.ssh("", git_out="yes\nno\nno\n")
        for legacy in ("../Config.php", "/etc/passwd.php", "classes/$(id).php", "classes/Config"):
            with self.assertRaises(server_facts.NoAnswer):
                server_facts.config("dh", "site.example", legacy)

    def test_config_with_any_other_answer_is_no_answer(self):
        self.ssh("", git_out="yes\nno\n")
        with self.assertRaisesRegex(server_facts.NoAnswer, "which config files"):
            server_facts.config("dh", "site.example", "classes/Config/Config.php")
        self.ssh("", git_out="yes\nno\nno\n", git_code=3)
        with self.assertRaises(server_facts.NoAnswer):
            server_facts.config("dh", "site.example", "classes/Config/Config.php")


if __name__ == "__main__":
    unittest.main()

    def test_backups_reads_the_answer_past_what_the_dotfiles_print(self):
        line = ("backups-answer: scripts=1 name=backup-07-site.example.sh sha=" + "c" * 64
                + " newest=1700000000 count=7 problem=no held=yes now=1700003600")
        self.ssh("", git_out="tmux new -A -s robone\n" + line + "\n")
        self.assertEqual({"scripts": 1, "name": "backup-07-site.example.sh", "sha256": "c" * 64,
                          "newest": 1700000000, "count": 7, "problem": False, "held": True, "now": 1700003600},
                         server_facts.backups("dh", "site.example/wwwroot"))

    def test_backups_with_nothing_installed(self):
        self.ssh("", git_out="backups-answer: scripts=0 name=- sha=- newest=0 count=0 problem=no held=no now=5\n")
        found = server_facts.backups("dh", "site.example")
        self.assertEqual((0, None, None, 0), (found["scripts"], found["name"], found["sha256"], found["count"]))

    def test_backups_never_opens_a_dump(self):
        log = os.path.join(self.dir, "asked")
        path = os.path.join(self.dir, "ssh-logging")
        with open(path, "w", encoding="utf-8") as handle:
            handle.write(f"#!/usr/bin/env bash\nprintf '%s\\n' \"$2\" > {log}\n"
                         "echo 'backups-answer: scripts=0 name=- sha=- newest=0 count=0 problem=no held=no now=5'\n")
        os.chmod(path, os.stat(path).st_mode | stat.S_IXUSR)
        os.environ["SCAN_SSH"] = path
        server_facts.backups("dh", "site.example")
        with open(log, encoding="utf-8") as handle:
            asked = handle.read()
        self.assertIn('d="$HOME/db-backups/$site"', asked)
        self.assertIn('sha256sum < "$d/$name"', asked)
        for reader in ("cat ", "gzip", "gunzip", "zcat", "php ", "grep", "head ", "tail ", "less", "source "):
            self.assertNotIn(reader, asked)

    def test_backups_is_for_dreamhost_only(self):
        self.ssh("", git_out="")
        with self.assertRaisesRegex(server_facts.NoAnswer, "not a DreamHost one"):
            server_facts.backups("box", "/var/www/site")

    def test_backups_with_any_other_answer_is_no_answer(self):
        for said in ("", "backups-answer: scripts=1 name=backup.sh sha=- newest=0 count=0 problem=no held=no now=5\n",
                     "backups-answer: scripts=1 name=backup-07-$(id).sh sha=- newest=0 count=0 problem=no held=no now=5\n"):
            self.ssh("", git_out=said)
            with self.assertRaisesRegex(server_facts.NoAnswer, "database dumps"):
                server_facts.backups("dh", "site.example")

    def test_where_reads_the_answer_past_what_the_dotfiles_print(self):
        self.ssh("", git_out="tmux new -A -s robone\nwhere-alias-answer: yes\n")
        self.assertTrue(server_facts.where("dh"))
        self.ssh("", git_out="where-alias-answer: no\n")
        self.assertFalse(server_facts.where("dh"))

    def test_where_with_no_answer_or_a_failed_login_is_no_answer(self):
        self.ssh("", git_out="tmux new -A -s robone\n")
        with self.assertRaisesRegex(server_facts.NoAnswer, "bash_aliases"):
            server_facts.where("dh")
        self.ssh("", git_out="where-alias-answer: yes\n", git_code=255)
        with self.assertRaises(server_facts.NoAnswer):
            server_facts.where("dh")
        with self.assertRaises(server_facts.NoAnswer):
            server_facts.where("dh; id")
