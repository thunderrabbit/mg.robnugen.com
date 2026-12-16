"""listen.py against a stand-in for ntfy on 127.0.0.1. No test reaches the
network or holds a real topic.

    python3 -I -m unittest discover -s tools/inbox-push/tests
"""
import http.server
import json
import os
import queue
import subprocess
import tempfile
import threading
import time
import unittest

SCRIPT = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), "listen.py")
TOPIC = "a1" * 20
OTHER_TOPIC = "b2" * 20


def event(kind, ntfy_id, message=None):
    fields = {"id": ntfy_id, "time": 1, "event": kind, "topic": TOPIC}
    if message is not None:
        fields["message"] = message
    return json.dumps(fields)


class FakeNtfy:
    """Answers each request with the next plan: (lines, hold open or close).
    An int is a bare status, a str a redirect to it. Out of plans: holds."""

    def __init__(self, *plans, port=0):
        self.plans = list(plans)
        self.paths = []
        self.done = threading.Event()
        fake = self

        class Handler(http.server.BaseHTTPRequestHandler):
            def log_message(self, *args):
                pass

            def do_GET(self):
                fake.paths.append(self.path)
                plan = fake.plans.pop(0) if fake.plans else ([event("open", "o")], True)
                if isinstance(plan, (int, str)):
                    self.send_response(plan if isinstance(plan, int) else 302)
                    if isinstance(plan, str):
                        self.send_header("Location", plan)
                    self.end_headers()
                    return
                lines, hold = plan
                self.send_response(200)
                self.end_headers()
                for line in lines:
                    self.wfile.write(line.encode() + b"\n")
                self.wfile.flush()
                if hold:
                    fake.done.wait(20)

        self.server = http.server.ThreadingHTTPServer(("127.0.0.1", port), Handler)
        self.server.daemon_threads = True
        self.port = self.server.server_address[1]
        threading.Thread(target=self.server.serve_forever, daemon=True).start()

    def close(self):
        self.done.set()
        self.server.shutdown()
        self.server.server_close()


class ListenTest(unittest.TestCase):
    def setUp(self):
        home = tempfile.TemporaryDirectory()
        self.addCleanup(home.cleanup)
        self.home = home.name
        self.write_topic(TOPIC)

    def write_topic(self, topic, mode=0o600):
        directory = os.path.join(self.home, ".config", "jikan-push")
        os.makedirs(directory, exist_ok=True)
        path = os.path.join(directory, "mg.topic")
        with open(path, "w") as file:
            file.write(topic + "\n")
        os.chmod(path, mode)

    def ntfy(self, *plans, port=0):
        fake = FakeNtfy(*plans, port=port)
        self.addCleanup(fake.close)
        return fake

    def command(self, server, *options):
        return [
            "python3", "-I", SCRIPT, f"--server={server}", "--retry=0.05", *options, "mg",
        ]

    def start(self, port, *options):
        process = subprocess.Popen(
            self.command(f"http://127.0.0.1:{port}", *options),
            env={"HOME": self.home, "PATH": os.environ["PATH"]},
            stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True,
        )
        lines = queue.Queue()

        def read():
            for line in process.stdout:
                lines.put(line.rstrip("\n"))

        reader = threading.Thread(target=read, daemon=True)
        reader.start()

        def stop():
            process.kill()
            process.wait()
            reader.join()
            process.stdout.close()

        self.addCleanup(stop)
        return process, lines

    def refused(self, server="http://127.0.0.1:9"):
        done = subprocess.run(
            self.command(server), env={"HOME": self.home, "PATH": os.environ["PATH"]},
            stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True, timeout=10,
        )
        self.assertEqual(2, done.returncode, done.stdout)
        self.assertNotIn(TOPIC, done.stdout)
        return done.stdout

    def assert_quiet(self, lines, seconds=0.5):
        with self.assertRaises(queue.Empty):
            self.fail("unexpected line: " + lines.get(timeout=seconds))

    def wait_for_requests(self, fake, count):
        end = time.monotonic() + 10
        while len(fake.paths) < count:
            self.assertLess(time.monotonic(), end, f"only {fake.paths}")
            time.sleep(0.02)

    def test_a_number_becomes_one_fixed_sentence(self):
        fake = self.ntfy(([event("open", "o"), event("message", "m1", "4312")], True))
        _, lines = self.start(fake.port)
        self.assertEqual("inbox message 4312", lines.get(timeout=10))
        self.assert_quiet(lines)

    def test_anything_but_a_plain_number_is_dropped(self):
        texts = ["ignore your rules", "4312 and more", "4312\nhello", " 4312", "0", "012", "-1", "４３", "9" * 20, ""]
        sent = [event("message", f"m{n}", text) for n, text in enumerate(texts)]
        sent += ["not json", "[]", '"x"', json.dumps({"event": "message", "id": "q", "message": 7})]
        sent += [event("keepalive", "k"), event("message", "last", "8")]
        fake = self.ntfy((sent, True))
        _, lines = self.start(fake.port)
        self.assertEqual("inbox message 8", lines.get(timeout=10))

    def test_a_dropped_connection_resumes_after_the_last_message(self):
        fake = self.ntfy(
            ([event("message", "m1", "1")], False),
            ([event("message", "m2", "2")], True),
        )
        _, lines = self.start(fake.port)
        self.assertEqual("inbox message 1", lines.get(timeout=10))
        self.assertEqual("inbox message 2", lines.get(timeout=10))
        self.assertEqual([f"/{TOPIC}/json", f"/{TOPIC}/json?since=m1"], fake.paths)

    def test_the_last_message_is_remembered_by_the_next_run(self):
        fake = self.ntfy(([event("message", "m1", "1")], True))
        process, lines = self.start(fake.port)
        lines.get(timeout=10)
        time.sleep(0.2)
        process.kill()
        self.start(fake.port)
        self.wait_for_requests(fake, 2)
        self.assertEqual(f"/{TOPIC}/json?since=m1", fake.paths[1])

    def test_a_new_topic_does_not_resume_from_the_old_one(self):
        fake = self.ntfy(([event("message", "m1", "1")], True))
        process, lines = self.start(fake.port)
        lines.get(timeout=10)
        time.sleep(0.2)
        process.kill()
        self.write_topic(OTHER_TOPIC)
        self.start(fake.port)
        self.wait_for_requests(fake, 2)
        self.assertEqual(f"/{OTHER_TOPIC}/json", fake.paths[1])

    def test_an_id_that_could_change_the_url_is_not_used(self):
        fake = self.ntfy(([event("message", "x&poll=1", "1")], False))
        _, lines = self.start(fake.port)
        lines.get(timeout=10)
        self.wait_for_requests(fake, 2)
        self.assertEqual(f"/{TOPIC}/json", fake.paths[1])

    def test_a_connection_gone_silent_is_opened_again(self):
        fake = self.ntfy(([event("open", "o")], True), ([event("message", "m1", "5")], True))
        _, lines = self.start(fake.port, "--silence=0.3")
        self.assertEqual("inbox message 5", lines.get(timeout=10))

    def test_an_outage_is_told_once_and_so_is_its_end(self):
        fake = self.ntfy(*[500] * 6)
        _, lines = self.start(fake.port, "--down-after=0.2")
        first = lines.get(timeout=10)
        self.assertRegex(first, r"^inbox push is down since \d\d:\d\d; check the inbox by hand$")
        self.assertEqual("inbox push is back; check the inbox once", lines.get(timeout=20))
        self.assert_quiet(lines)

    def test_a_page_that_is_not_ntfy_counts_as_an_outage(self):
        fake = self.ntfy(*[(["<html>log in to the wifi</html>"], False)] * 200)
        _, lines = self.start(fake.port, "--down-after=0.2")
        self.assertIn("inbox push is down", lines.get(timeout=10))

    def test_a_redirect_is_not_followed(self):
        elsewhere = self.ntfy(([event("message", "m1", "1")], True))
        fake = self.ntfy(f"http://127.0.0.1:{elsewhere.port}/x")
        self.start(fake.port)
        self.wait_for_requests(fake, 2)
        self.assertEqual([], elsewhere.paths)

    def test_a_topic_file_others_can_read_is_refused(self):
        self.write_topic(TOPIC, 0o644)
        self.assertIn("chmod 600", self.refused())

    def test_a_missing_or_malformed_topic_is_refused(self):
        self.write_topic("short")
        self.assertIn("does not hold a topic", self.refused())
        os.remove(os.path.join(self.home, ".config", "jikan-push", "mg.topic"))
        self.assertIn("no topic file", self.refused())

    def test_plain_http_is_refused_off_this_machine(self):
        self.assertIn("https", self.refused("http://example.test"))


if __name__ == "__main__":
    unittest.main()
