-- One answer of an FS server's facts key, written by tools/import_fs_sweep.php
-- from what tools/ec2-sweep/sweep_fs.sh read. The server is an ec2_servers
-- row; its first answer also sets ec2_servers.login_confirmed_on, once.
--
-- answered_at_utc is the server's own clock (fs-deets.sh's answered_at_utc),
-- so a stale answer can be told from a fresh one. facts_json is the whole
-- answer as one JSON object of name => string, "" meaning the server could
-- not tell; the FS steps read the newest row. Text, not a JSON column: the
-- facts are only ever read whole.

CREATE TABLE fs_sweeps (
    fs_sweep_id     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ec2_server_id   INT UNSIGNED NOT NULL,
    answered_at_utc DATETIME     NOT NULL,
    facts_json      TEXT         NOT NULL,
    KEY ix_fs_sweep_server_time (ec2_server_id, answered_at_utc),
    FOREIGN KEY (ec2_server_id) REFERENCES ec2_servers(ec2_server_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
