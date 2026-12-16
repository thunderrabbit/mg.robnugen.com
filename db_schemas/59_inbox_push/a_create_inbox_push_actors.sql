-- Which actors are woken by a push when an inbox message for them is saved
-- (Inbox\Push\Pusher). No row, or is_on = 0, means no push. Written by
-- tools/inbox_push.php.
--
-- The ntfy topic is not stored: Inbox\Push\Topic works it out from the
-- inbox_push_secret setting, the actor and topic_version. Raising the version
-- replaces a topic that leaked, so a row is switched off, never deleted.

CREATE TABLE inbox_push_actors (
    push_actor_aiu_id INT UNSIGNED NOT NULL PRIMARY KEY,
    topic_version     INT UNSIGNED NOT NULL DEFAULT 1,
    is_on             TINYINT(1)   NOT NULL DEFAULT 1,
    FOREIGN KEY (push_actor_aiu_id) REFERENCES agent_inbox_user(aiu_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
