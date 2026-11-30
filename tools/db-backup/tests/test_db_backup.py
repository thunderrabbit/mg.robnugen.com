"""backup.sh and install.sh against a made-up server: a fake ssh that runs
the command in a pretend home here, a fake mg, and stand-ins for mysqldump
and crontab. No test reaches a real server or holds a real password.

    python3 -I -m unittest discover -s tools/db-backup/tests
"""
import json
import os
import shutil
import stat
import subprocess
import tempfile
import unittest

TOOLS = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
BACKUP = os.path.join(TOOLS, "backup.sh")
INSTALL = os.path.join(TOOLS, "install.sh")
SITE = "example.test"

# Awkward on purpose: every character here has broken a script before.
PASSWORD = "it's pa$s w\\ord|x=y \"q\""

ARRAY_CONFIG = """<?php
return [
    'dbHost' => 'db.example.test',
    'dbName' => 'exampledb',
    'dbUser' => "example_user",
    'dbPass' => 'it\\'s pa$s w\\\\ord|x=y "q"',
];
"""

FAKE_SSH = """#!/bin/bash
# Plays the site's server: logs the call, and runs the command in its home.
printf 'ssh %s\\n' "${*:0:400}" >> "$DB_BACKUP_LOG"
shift
cd "$HOME" && bash -c "$1"
"""

# Prints what FAKE_DUMP holds, as mysqldump prints a dump, and logs how it
# was started and what its settings file held.
FAKE_MYSQLDUMP = """#!/bin/bash
{
    echo "mysqldump"
    printf 'arg %s\\n' "$@"
    file="${1#--defaults-extra-file=}"
    echo "mode $(stat -c %a "$file")"
    sed 's/^/file /' "$file"
} >> "$DB_BACKUP_LOG"
if [ -f "$HOME/mysqldump-fails" ]; then
    echo "mysqldump: Got error: 1045" >&2
    exit 2
fi
cat "$HOME/fake-dump"
"""

FAKE_CRONTAB = """#!/bin/bash
# The user's crontab is the file $HOME/crontab; no file is "no crontab".
if [ -f "$HOME/crontab-broken" ]; then
    echo "crontab: cannot read the spool" >&2
    exit 1
fi
case "$1" in
    -l)
        if [ -f "$HOME/crontab" ]; then cat "$HOME/crontab"; else echo "no crontab for someone" >&2; exit 1; fi ;;
    -) cat > "$HOME/crontab" ;;
    *) exit 2 ;;
esac
"""


@unittest.skipUnless(shutil.which("php"), "needs a php to play the server's")
class DbBackupCase(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.mkdtemp(prefix="db-backup-test-")
        self.addCleanup(shutil.rmtree, self.tmp, ignore_errors=True)
        self.bin = self.path("bin")
        self.home = self.path("home")
        self.log = self.path("log")
        self.checkout = self.path("work", "rob", SITE)
        self.server_checkout = os.path.join(self.home, SITE)
        self.backups = os.path.join(self.home, "db-backups", SITE)
        for directory in (self.bin, self.checkout, os.path.join(self.server_checkout, "wwwroot")):
            os.makedirs(directory)
        subprocess.run(["git", "init", "-q", self.checkout], check=True)
        subprocess.run(["git", "init", "-q", self.server_checkout], check=True)
        for name, text in (("ssh", FAKE_SSH), ("mysqldump", FAKE_MYSQLDUMP), ("crontab", FAKE_CRONTAB)):
            self.executable(os.path.join(self.bin, name), text)
        self.write(os.path.join(self.server_checkout, "site_config.php"), ARRAY_CONFIG)
        self.database_holds(2000)
        self.mg_says(self.facts())

    def path(self, *parts):
        return os.path.join(self.tmp, *parts)

    def write(self, path, text):
        os.makedirs(os.path.dirname(path), exist_ok=True)
        with open(path, "w") as handle:
            handle.write(text)

    def executable(self, path, text):
        self.write(path, text)
        os.chmod(path, os.stat(path).st_mode | stat.S_IXUSR)

    def database_holds(self, rows, finished=True):
        """What the fake mysqldump prints: rows that do not compress away, then its last line."""
        lines = ["INSERT INTO t VALUES ('" + os.urandom(24).hex() + "');" for _ in range(rows)]
        if finished:
            lines.append("-- Dump completed on 2026-11-30 12:00:00")
        self.write(os.path.join(self.home, "fake-dump"), "\n".join(lines) + "\n")

    def facts(self, directory=SITE + "/wwwroot", php_current="", shortcodes=(), site=True):
        return {
            "site": {"shortcode": "ex"} if site else None,
            "shortcodes": list(shortcodes),
            "facts": {"shortcode": "ex", "server": {"ssh_alias": "example-alias", "directory": directory},
                      "server_problem": None, "php_current": php_current},
            "steps_commit": "0" * 40,
        }

    def mg_says(self, reply):
        self.executable(self.path("fake-mg"), "#!/bin/bash\ncat <<'JSON'\n" + json.dumps(reply) + "\nJSON\n")

    def environment(self, **more):
        return {
            "PATH": self.bin + os.pathsep + os.environ["PATH"],
            "HOME": self.home,
            "WORK_ROOT": self.path("work"),
            "SCAN_SITE_CMD": self.path("fake-mg"),
            "DB_BACKUP_LOG": self.log,
            **more,
        }

    def install(self, *arguments):
        return subprocess.run(["bash", INSTALL, *arguments], cwd=self.checkout, env=self.environment(),
                              capture_output=True, text=True, stdin=subprocess.DEVNULL, timeout=60)

    def place(self, keep=3):
        """Put backup.sh where install.sh would, without running install.sh."""
        name = os.path.join(self.backups, f"backup-{keep:02d}-{SITE}.sh")
        os.makedirs(self.backups, exist_ok=True)
        shutil.copy(BACKUP, name)
        os.chmod(name, 0o700)
        return name

    def dump(self, script, stamp):
        return subprocess.run([script, SITE + "/wwwroot"], cwd=self.tmp,
                              env=self.environment(DB_BACKUP_STAMP=stamp),
                              capture_output=True, text=True, stdin=subprocess.DEVNULL, timeout=60)

    def kept(self):
        return sorted(name for name in os.listdir(self.backups) if name.endswith(".sql.gz"))

    def beside(self):
        return sorted(os.listdir(self.backups))

    def logged(self):
        if not os.path.exists(self.log):
            return []
        with open(self.log) as handle:
            return handle.read().splitlines()

    def crontab(self):
        path = os.path.join(self.home, "crontab")
        if not os.path.exists(path):
            return []
        with open(path) as handle:
            return handle.read().splitlines()


class BackupTest(DbBackupCase):
    def test_a_good_dump_is_kept_under_the_sites_name(self):
        done = self.dump(self.place(), "20261130-010000")
        self.assertEqual(0, done.returncode, done.stderr)
        self.assertEqual([SITE + "-20261130-010000.sql.gz"], self.kept())
        self.assertEqual(f"{SITE}: dumped; the newest 3 are kept.\n", done.stdout)
        self.assertEqual("600", oct(os.stat(os.path.join(self.backups, self.kept()[0])).st_mode)[-3:])

    def test_the_number_kept_comes_from_the_scripts_name(self):
        script = self.place(keep=2)
        for day in range(1, 5):
            self.assertEqual(0, self.dump(script, f"2026120{day}-010000").returncode)
        self.assertEqual([SITE + "-20261203-010000.sql.gz", SITE + "-20261204-010000.sql.gz"], self.kept())

    def test_the_password_reaches_mysqldump_only_through_a_file_it_removes(self):
        done = self.dump(self.place(), "20261130-010000")
        lines = self.logged()
        given = lines[lines.index("mysqldump") + 1:]
        self.assertRegex(given[0], r"^arg --defaults-extra-file=.*/\.my-.*\.cnf$")
        self.assertEqual(["arg --single-transaction", "arg --no-tablespaces", "arg --routines", "arg --triggers",
                          "arg exampledb", "mode 600"], given[1:7])
        self.assertIn('file host="db.example.test"', given)
        self.assertIn('file password="' + PASSWORD.replace("\\", "\\\\").replace('"', '\\"') + '"', given)
        for line in lines:
            if line.startswith("arg "):
                self.assertNotIn("pa$s", line)
        self.assertNotIn("pa$s", done.stdout + done.stderr)
        self.assertEqual([], [name for name in self.beside() if name.endswith(".cnf")])

    def test_a_failed_dump_keeps_nothing_new_and_deletes_nothing(self):
        script = self.place(keep=1)
        self.dump(script, "20261201-010000")
        self.write(os.path.join(self.home, "mysqldump-fails"), "")
        done = self.dump(script, "20261202-010000")
        self.assertEqual(1, done.returncode)
        self.assertEqual([SITE + "-20261201-010000.sql.gz"], self.kept())
        self.assertIn("last-problem", self.beside())
        self.assertIn("last-error.log", self.beside())
        self.assertEqual([], [name for name in self.beside() if name.endswith(".partial")])
        os.remove(os.path.join(self.home, "mysqldump-fails"))
        self.assertEqual(0, self.dump(script, "20261203-010000").returncode)
        self.assertNotIn("last-problem", self.beside())
        self.assertNotIn("last-error.log", self.beside())

    def test_a_dump_cut_short_is_not_kept(self):
        script = self.place(keep=1)
        self.dump(script, "20261201-010000")
        self.database_holds(2000, finished=False)
        done = self.dump(script, "20261202-010000")
        self.assertEqual(1, done.returncode)
        self.assertIn("cut short", done.stderr)
        self.assertEqual([SITE + "-20261201-010000.sql.gz"], self.kept())

    def test_an_emptied_database_does_not_push_out_the_good_dumps(self):
        script = self.place(keep=2)
        self.dump(script, "20261201-010000")
        self.dump(script, "20261202-010000")
        self.database_holds(5)
        for day in range(3, 7):
            done = self.dump(script, f"2026120{day}-010000")
            self.assertEqual(1, done.returncode)
            self.assertIn("pruning is held", done.stderr)
        self.assertEqual(6, len(self.kept()))
        self.assertIn(SITE + "-20261201-010000.sql.gz", self.kept())
        self.assertIn("pruning-held", self.beside())
        # A person looks, and removes the file: pruning goes on.
        os.remove(os.path.join(self.backups, "pruning-held"))
        self.assertEqual(0, self.dump(script, "20261207-010000").returncode)
        self.assertEqual(2, len(self.kept()))

    def test_a_config_that_cannot_be_read_says_so_and_names_no_value(self):
        self.write(os.path.join(self.server_checkout, "site_config.php"),
                   "<?php\nreturn [\n    'dbPass' => 'secret-on-the-broken-line\n];\n")
        done = self.dump(self.place(), "20261130-010000")
        self.assertEqual(1, done.returncode)
        self.assertIn("database settings could not be read", done.stderr)
        self.assertNotIn("secret-on-the-broken-line", done.stdout + done.stderr)
        self.assertEqual([], self.kept())

    def test_it_refuses_to_run_under_another_name(self):
        os.makedirs(self.backups)
        wrong = os.path.join(self.backups, "backup.sh")
        shutil.copy(BACKUP, wrong)
        os.chmod(wrong, 0o700)
        self.assertEqual(2, self.dump(wrong, "20261130-010000").returncode)
        other = os.path.join(self.backups, "backup-03-another.test.sh")
        shutil.copy(BACKUP, other)
        os.chmod(other, 0o700)
        self.assertEqual(2, self.dump(other, "20261130-010000").returncode)
        self.assertEqual([], self.kept())


class InstallTest(DbBackupCase):
    def test_installs_the_script_the_cron_line_and_a_first_dump(self):
        done = self.install()
        self.assertEqual(0, done.returncode, done.stdout + done.stderr)
        script = os.path.join(self.backups, f"backup-07-{SITE}.sh")
        with open(script) as there, open(BACKUP) as source:
            self.assertEqual(source.read(), there.read())
        self.assertEqual("700", oct(os.stat(script).st_mode)[-3:])
        self.assertEqual("700", oct(os.stat(self.backups).st_mode)[-3:])
        self.assertEqual(1, len(self.crontab()))
        self.assertRegex(self.crontab()[0], r"^\d{1,2} [1-4] \* \* \* " + script.replace(".", r"\.")
                         + r" example\.test/wwwroot php > /dev/null 2>&1$")
        self.assertEqual(1, len(self.kept()))
        self.assertIn("is in place, keeping 7 dumps, daily at 0", done.stdout)
        self.assertIn("ex: the first run made a dump.", done.stdout)

    def test_a_second_install_adds_no_second_line(self):
        self.install()
        before = self.crontab()
        self.assertEqual(0, self.install().returncode)
        self.assertEqual(before, self.crontab())
        self.assertEqual(1, len([name for name in self.beside() if name.startswith("backup-")]))

    def test_a_new_keep_leaves_one_script_and_one_line(self):
        self.install()
        done = self.install("--keep=14")
        self.assertEqual(0, done.returncode, done.stdout + done.stderr)
        self.assertEqual([f"backup-14-{SITE}.sh"], [name for name in self.beside() if name.startswith("backup-")])
        self.assertEqual(1, len(self.crontab()))
        self.assertIn(f"/backup-14-{SITE}.sh ", self.crontab()[0])

    def test_without_keep_a_site_keeps_what_it_has(self):
        self.install("--keep=14")
        self.install()
        self.assertEqual([f"backup-14-{SITE}.sh"], [name for name in self.beside() if name.startswith("backup-")])

    def test_other_cron_lines_are_left_alone(self):
        others = ["MAILTO=someone@example.test", "5 4 * * * /home/someone/other.sh"]
        self.write(os.path.join(self.home, "crontab"), "\n".join(others) + "\n")
        self.install()
        self.install("--keep=2")
        self.assertEqual(others, self.crontab()[:2])
        self.assertEqual(3, len(self.crontab()))

    def test_a_crontab_that_cannot_be_read_is_not_written(self):
        self.write(os.path.join(self.home, "crontab"), "5 4 * * * /home/someone/other.sh\n")
        self.write(os.path.join(self.home, "crontab-broken"), "")
        done = self.install()
        self.assertEqual(1, done.returncode)
        self.assertIn("crontab could not be read, so nothing was changed", done.stdout)
        os.remove(os.path.join(self.home, "crontab-broken"))
        self.assertEqual(["5 4 * * * /home/someone/other.sh"], self.crontab())
        self.assertFalse(os.path.exists(self.backups))

    def test_dry_run_changes_nothing(self):
        done = self.install("--dry-run")
        self.assertEqual(0, done.returncode, done.stdout + done.stderr)
        self.assertRegex(done.stdout, r"^ex: would install ~/db-backups/example\.test/backup-07-example\.test\.sh, "
                                      r"keeping 7 dumps, daily at 0[1-4]:\d\d by the server's clock\.\n$")
        self.assertFalse(os.path.exists(os.path.join(self.home, "db-backups")))
        self.assertEqual([], self.crontab())
        self.assertNotIn("mysqldump", self.logged())

    def test_uses_the_served_php_when_mg_knows_it(self):
        self.mg_says(self.facts(php_current="8.5"))
        done = self.install()
        self.assertIn(" example.test/wwwroot /usr/local/php85/bin/php > /dev/null", self.crontab()[0])
        # This machine has no such php, so the first run here makes no dump, and install says so.
        self.assertEqual(1, done.returncode)
        self.assertIn("ex: the first run made no dump", done.stdout)

    def test_refuses_a_keep_that_is_not_1_to_99(self):
        for keep in ("0", "100", "seven", "07", ""):
            done = self.install("--keep=" + keep)
            if keep == "":
                continue    # an empty --keep is no --keep
            self.assertEqual(1, done.returncode, keep)
            self.assertIn("--keep takes a number from 1 to 99", done.stderr)

    def test_an_ec2_site_gets_a_sentence(self):
        self.mg_says(self.facts(directory="/var/www/example/current"))
        done = self.install()
        self.assertEqual(1, done.returncode)
        self.assertIn("not on DreamHost", done.stderr)
        self.assertEqual([], [line for line in self.logged() if line.startswith("ssh ")])

    def test_the_password_is_in_nothing_install_prints(self):
        done = self.install()
        self.assertNotIn("pa$s", done.stdout + done.stderr)
        for line in self.logged():
            if line.startswith(("arg ", "ssh ")):
                self.assertNotIn("pa$s", line)


if __name__ == "__main__":
    unittest.main()
