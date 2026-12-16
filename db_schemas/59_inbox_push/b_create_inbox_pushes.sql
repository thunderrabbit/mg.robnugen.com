-- One row per push attempted: that message, to that actor. It keeps a message
-- that is saved again from pushing twice, and is what the hourly cap counts.
-- pushed_at_utc is written from PHP, in UTC.

CREATE TABLE inbox_pushes (
    pushed_message_id INT UNSIGNED NOT NULL,
    pushed_aiu_id     INT UNSIGNED NOT NULL,
    pushed_at_utc     DATETIME     NOT NULL,
    PRIMARY KEY (pushed_message_id, pushed_aiu_id),
    KEY ix_pushed_aiu_time (pushed_aiu_id, pushed_at_utc),
    FOREIGN KEY (pushed_message_id) REFERENCES agent_inbox(message_id) ON DELETE CASCADE,
    FOREIGN KEY (pushed_aiu_id) REFERENCES agent_inbox_user(aiu_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
