<?php

declare(strict_types=1);

namespace Inbox\Push;

/**
 * The inbox_push_actors and inbox_pushes tables: who is woken by a push, and
 * which messages have pushed.
 */
class PushStore
{
    public function __construct(private readonly \PDO $pdo)
    {
    }

    /**
     * The actor a saved message should wake, with its topic version, or null.
     *
     * None for a broadcast (no recipient), a message to oneself, one the
     * inbox still hides or that is finished with, one that already pushed to
     * this actor, or once the actor has had $most pushes since $since. The
     * recipient must belong to the message's account: an inbox_visibility row
     * can allow a message to another account's actor, but not waking it.
     *
     * @return array{aiu_id: int, version: int}|null
     */
    public function actorToWake(int $message_id, int $user_id, \DateTimeImmutable $since, int $most): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT p.push_actor_aiu_id, p.topic_version
             FROM agent_inbox i
             JOIN agent_inbox_user a ON a.aiu_id = i.recipient_aiu AND a.user_id = i.user_id
             JOIN inbox_push_actors p ON p.push_actor_aiu_id = a.aiu_id AND p.is_on = 1
             WHERE i.message_id = ? AND i.user_id = ?
               AND (i.sender_aiu IS NULL OR i.sender_aiu <> i.recipient_aiu)
               AND (i.show_date IS NULL OR i.show_date <= NOW())
               AND i.done_at IS NULL AND i.archived_at IS NULL
               AND NOT EXISTS (
                    SELECT 1 FROM inbox_pushes
                    WHERE pushed_message_id = i.message_id AND pushed_aiu_id = a.aiu_id)"
        );
        $stmt->execute([$message_id, $user_id]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }
        $aiu_id = \Field::int($row, 'push_actor_aiu_id');

        $count = $this->pdo->prepare(
            "SELECT COUNT(*) FROM inbox_pushes WHERE pushed_aiu_id = ? AND pushed_at_utc > ?"
        );
        $count->execute([$aiu_id, self::utc($since)]);
        if (\Field::toInt($count->fetchColumn()) >= $most) {
            return null;
        }
        return ['aiu_id' => $aiu_id, 'version' => \Field::int($row, 'topic_version')];
    }

    public function addPush(int $message_id, int $aiu_id, \DateTimeImmutable $at): void
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO inbox_pushes (pushed_message_id, pushed_aiu_id, pushed_at_utc) VALUES (?, ?, ?)"
        );
        $stmt->execute([$message_id, $aiu_id, self::utc($at)]);
    }

    /**
     * The version of an actor's topic, or null while its push is off.
     */
    public function topicVersion(int $aiu_id): ?int
    {
        $stmt = $this->pdo->prepare(
            "SELECT topic_version FROM inbox_push_actors WHERE push_actor_aiu_id = ? AND is_on = 1"
        );
        $stmt->execute([$aiu_id]);
        $version = $stmt->fetchColumn();
        return $version === false ? null : \Field::toInt($version);
    }

    /**
     * Switches an actor's push on, with the topic version it had before.
     */
    public function turnOn(int $aiu_id): void
    {
        $stmt = $this->pdo->prepare("SELECT 1 FROM inbox_push_actors WHERE push_actor_aiu_id = ?");
        $stmt->execute([$aiu_id]);
        $this->pdo->prepare(
            $stmt->fetchColumn() === false
                ? "INSERT INTO inbox_push_actors (push_actor_aiu_id) VALUES (?)"
                : "UPDATE inbox_push_actors SET is_on = 1 WHERE push_actor_aiu_id = ?"
        )->execute([$aiu_id]);
    }

    public function turnOff(int $aiu_id): void
    {
        $this->pdo->prepare("UPDATE inbox_push_actors SET is_on = 0 WHERE push_actor_aiu_id = ?")
            ->execute([$aiu_id]);
    }

    public function raiseVersion(int $aiu_id): void
    {
        $this->pdo->prepare(
            "UPDATE inbox_push_actors SET topic_version = topic_version + 1 WHERE push_actor_aiu_id = ?"
        )->execute([$aiu_id]);
    }

    public function actorName(int $aiu_id): ?string
    {
        $stmt = $this->pdo->prepare("SELECT name FROM agent_inbox_user WHERE aiu_id = ?");
        $stmt->execute([$aiu_id]);
        $name = $stmt->fetchColumn();
        return is_string($name) ? $name : null;
    }

    private static function utc(\DateTimeImmutable $at): string
    {
        return $at->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
