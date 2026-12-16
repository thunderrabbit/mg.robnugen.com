<?php

declare(strict_types=1);

namespace Tests\Unit\Inbox;

/**
 * The tables an inbox push reads and writes, in an in-memory SQLite whose
 * NOW() is 2026-06-15 12:00:00.
 *
 * Account 1: actors 10 (a human), 11 and 12, with push on for 11 only.
 * Account 2: actor 20, with push on.
 */
final class PushSchema
{
    public static function create(): \Pdo\Sqlite
    {
        $pdo = new \Pdo\Sqlite('sqlite::memory:');
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $pdo->createFunction('NOW', static fn (): string => '2026-06-15 12:00:00', 0);
        $pdo->exec('CREATE TABLE agent_inbox_user (
            aiu_id INTEGER PRIMARY KEY, user_id INTEGER NOT NULL, name TEXT NOT NULL
        )');
        $pdo->exec('CREATE TABLE agent_inbox (
            message_id INTEGER PRIMARY KEY, user_id INTEGER NOT NULL,
            sender_aiu INTEGER NULL, recipient_aiu INTEGER NULL, show_date TEXT NULL,
            done_at TEXT NULL, archived_at TEXT NULL
        )');
        $pdo->exec('CREATE TABLE inbox_push_actors (
            push_actor_aiu_id INTEGER PRIMARY KEY,
            topic_version INTEGER NOT NULL DEFAULT 1, is_on INTEGER NOT NULL DEFAULT 1
        )');
        $pdo->exec('CREATE TABLE inbox_pushes (
            pushed_message_id INTEGER NOT NULL, pushed_aiu_id INTEGER NOT NULL,
            pushed_at_utc TEXT NOT NULL, PRIMARY KEY (pushed_message_id, pushed_aiu_id)
        )');
        $pdo->exec("INSERT INTO agent_inbox_user VALUES
            (10, 1, 'Person'), (11, 1, 'Helper'), (12, 1, 'Quiet'), (20, 2, 'Other')");
        $pdo->exec('INSERT INTO inbox_push_actors (push_actor_aiu_id) VALUES (11), (20)');
        return $pdo;
    }
}
