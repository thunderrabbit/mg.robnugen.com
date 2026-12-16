#!/usr/bin/python3 -I
"""Prints one line each time mg has a new inbox message for an agent.

    tools/inbox-push/listen.py <name>

Run it under Claude Code's Monitor tool: each line wakes the session, which
then reads the message itself with list_inbox. It connects out to ntfy and
holds the connection open, so it works from any network and needs no jikan key.

The topic is read from ~/.config/jikan-push/<name>.topic (mode 600). Whoever
knows a topic can post to it, past mg's rules on who may write to whom. So
nothing that arrives is ever printed: a message that is a plain number becomes
"inbox message <number>", and anything else is dropped.

The last message's ntfy id is kept in ~/.local/state/jikan-push/<name>.json, so
the next connection, or the next run, gets what arrived in between. ntfy.sh
keeps messages for 12 hours; after longer than that, check the inbox.
"""
import argparse
import hashlib
import http.client
import json
import os
import re
import stat
import sys
import time
import urllib.request

TOPIC = re.compile(r"[A-Za-z0-9_-]{32,64}")
NTFY_ID = re.compile(r"[A-Za-z0-9]{1,64}")
MESSAGE_ID = re.compile(r"[1-9][0-9]{0,18}")
NTFY_EVENTS = ("open", "keepalive", "message")
LONGEST_LINE = 65536


class NoRedirect(urllib.request.HTTPRedirectHandler):
    """A redirect would hand the topic to another address."""

    def redirect_request(self, *args):
        return None


def refuse(reason):
    print(f"listen.py: {reason}", file=sys.stderr)
    sys.exit(2)


def read_topic(name):
    path = os.path.expanduser(f"~/.config/jikan-push/{name}.topic")
    try:
        with open(path, encoding="ascii", errors="replace") as file:
            if stat.S_IMODE(os.fstat(file.fileno()).st_mode) & 0o077:
                refuse(f"others can read {path}; chmod 600 it")
            topic = file.read(1000).strip()
    except FileNotFoundError:
        refuse(f"no topic file at {path}")
    if not TOPIC.fullmatch(topic):
        refuse(f"{path} does not hold a topic")
    return topic


class LastSeen:
    """The ntfy id to resume after, kept with a hash of the topic it is from."""

    def __init__(self, name, topic):
        self.path = os.path.expanduser(f"~/.local/state/jikan-push/{name}.json")
        self.topic_hash = hashlib.sha256(topic.encode()).hexdigest()
        self.ntfy_id = None
        try:
            with open(self.path) as file:
                saved = json.load(file)
            if saved["topic_sha256"] == self.topic_hash and NTFY_ID.fullmatch(saved["ntfy_id"]):
                self.ntfy_id = saved["ntfy_id"]
        except (OSError, ValueError, KeyError, TypeError):
            pass

    def save(self, ntfy_id):
        if not isinstance(ntfy_id, str) or not NTFY_ID.fullmatch(ntfy_id):
            return
        self.ntfy_id = ntfy_id
        os.makedirs(os.path.dirname(self.path), mode=0o700, exist_ok=True)
        partial = f"{self.path}.{os.getpid()}"
        with open(partial, "w") as file:
            json.dump({"topic_sha256": self.topic_hash, "ntfy_id": ntfy_id}, file)
        os.replace(partial, self.path)


def events(url, silence):
    """The ntfy events of one connection, until it closes or goes silent.

    ntfy sends a keepalive every 45 seconds or so. Without one for `silence`
    seconds the connection is dead, as after a change of network.
    """
    opener = urllib.request.build_opener(NoRedirect)
    with opener.open(url, timeout=silence) as response:
        while line := response.readline(LONGEST_LINE):
            try:
                event = json.loads(line)
            except ValueError:
                continue
            if isinstance(event, dict) and event.get("event") in NTFY_EVENTS:
                yield event


def listen(server, topic, last_seen, options):
    alive_at = time.time()
    told_down = False
    wait = options.retry
    while True:
        url = f"{server}/{topic}/json"
        if last_seen.ntfy_id:
            url += f"?since={last_seen.ntfy_id}"
        try:
            for event in events(url, options.silence):
                alive_at = time.time()
                wait = options.retry
                if told_down:
                    told_down = False
                    print("inbox push is back; check the inbox once", flush=True)
                if event["event"] != "message":
                    continue
                text = event.get("message")
                if isinstance(text, str) and MESSAGE_ID.fullmatch(text):
                    print(f"inbox message {text}", flush=True)
                last_seen.save(event.get("id"))
        except (OSError, http.client.HTTPException):
            pass  # urllib's errors are OSErrors. Try again below.
        if not told_down and time.time() - alive_at > options.down_after:
            told_down = True
            since = time.strftime("%H:%M", time.localtime(alive_at))
            print(f"inbox push is down since {since}; check the inbox by hand", flush=True)
        time.sleep(wait)
        wait = min(wait * 2, options.retry * 30)


def main():
    parser = argparse.ArgumentParser(description="Print a line for each new inbox message.")
    parser.add_argument("name", help="whose topic file to use: ~/.config/jikan-push/<name>.topic")
    parser.add_argument("--server", default="https://ntfy.sh")
    parser.add_argument("--retry", type=float, default=2, help="first wait before reconnecting, in seconds")
    parser.add_argument("--silence", type=float, default=120, help="seconds without a keepalive that mean dead")
    parser.add_argument("--down-after", type=float, default=300, help="seconds of outage before saying so")
    options = parser.parse_args()
    if not re.fullmatch(r"[A-Za-z0-9_-]+", options.name):
        refuse("a name is letters, digits, - and _")
    server = options.server.rstrip("/")
    if not re.match(r"https://|http://127\.0\.0\.1(:|$)", server):
        refuse("the server must be https")
    topic = read_topic(options.name)
    try:
        listen(server, topic, LastSeen(options.name, topic), options)
    except KeyboardInterrupt:
        pass


if __name__ == "__main__":
    main()
