"""setup.sh with a fake ssh that answers as tools/inbox_push.php would."""
import os
import stat
import subprocess
import tempfile
import unittest

SCRIPT = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), "setup.sh")
TOPIC = "0123456789abcdef" * 2 + "01234567"
FAKE_SSH = '#!/bin/bash\nprintf "%s\\n" "$*" >> "$HOME/ssh.log"\nprintf "%s\\n" "$FAKE_ANSWER"\nexit "${FAKE_EXIT:-0}"\n'


class SetupTest(unittest.TestCase):
    def setUp(self):
        home = tempfile.TemporaryDirectory()
        self.addCleanup(home.cleanup)
        self.home = home.name
        os.mkdir(os.path.join(self.home, "bin"))
        ssh = os.path.join(self.home, "bin", "ssh")
        with open(ssh, "w") as file:
            file.write(FAKE_SSH)
        os.chmod(ssh, 0o755)
        self.topic_file = os.path.join(self.home, ".config", "jikan-push", "mg.topic")

    def run_setup(self, *args, answer=TOPIC, status=0):
        env = {"HOME": self.home, "PATH": f"{self.home}/bin:{os.environ['PATH']}",
               "FAKE_ANSWER": answer, "FAKE_EXIT": str(status)}
        done = subprocess.run([SCRIPT, *args], env=env, stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True)
        self.assertNotIn(TOPIC, done.stdout)
        return done

    def asked(self):
        with open(os.path.join(self.home, "ssh.log")) as file:
            return file.read()

    def test_on_writes_the_topic_for_this_user_only_and_never_shows_it(self):
        self.assertEqual(0, self.run_setup("mg", "35").returncode)
        with open(self.topic_file) as file:
            self.assertEqual(TOPIC + "\n", file.read())
        self.assertEqual(0o600, stat.S_IMODE(os.stat(self.topic_file).st_mode))
        self.assertTrue(self.asked().endswith("tools/inbox_push.php on 35\n"))

    def test_an_answer_that_is_not_a_topic_writes_nothing(self):
        self.assertEqual(1, self.run_setup("mg", "35", answer="Warning: something").returncode)
        self.assertFalse(os.path.exists(self.topic_file))

    def test_a_refusal_by_the_server_keeps_the_old_topic(self):
        self.run_setup("mg", "35")
        self.assertNotEqual(0, self.run_setup("--new-topic", "mg", "35", answer="", status=1).returncode)
        self.assertTrue(os.path.exists(self.topic_file))

    def test_off_removes_the_topic(self):
        self.run_setup("mg", "35")
        self.assertEqual(0, self.run_setup("--off", "mg", "35", answer="Push is off.").returncode)
        self.assertFalse(os.path.exists(self.topic_file))

    def test_bad_arguments_never_reach_the_server(self):
        for args in ([], ["mg"], ["../mg", "35"], ["mg", "35; ls"], ["mg", "0"]):
            self.assertEqual(2, self.run_setup(*args).returncode, args)
        self.assertFalse(os.path.exists(os.path.join(self.home, "ssh.log")))


if __name__ == "__main__":
    unittest.main()
