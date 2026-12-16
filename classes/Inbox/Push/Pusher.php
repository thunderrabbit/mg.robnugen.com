<?php

declare(strict_types=1);

namespace Inbox\Push;

/**
 * Wakes the recipient of a saved inbox message: posts the message's number,
 * and nothing else, to the recipient's ntfy topic, where
 * tools/inbox-push/listen.py turns it into a line its session sees.
 *
 * This is not a way to send. It is called after a message is saved, so who
 * may write to whom was settled before it, by Inbox\Visibility.
 */
final readonly class Pusher
{
    /** Two agents that wake each other can go round in a loop. */
    public const int MOST_PER_HOUR = 30;

    /**
     * @param \Closure(string, string): void $post sends a body to a topic, or throws
     * @param \Closure(): \DateTimeImmutable $now
     */
    public function __construct(
        private PushStore $store,
        private ?Topic $topic,
        private \Closure $post,
        private \Closure $now,
    ) {
    }

    public static function forConfig(\Config\Settings $config, \PDO $pdo): self
    {
        return new self(
            new PushStore($pdo),
            $config->inbox_push_secret === '' ? null : new Topic($config->inbox_push_secret),
            new Ntfy($config->inbox_push_server)->post(...),
            static fn (): \DateTimeImmutable => new \DateTimeImmutable(),
        );
    }

    /**
     * Call after a message is added, or its recipient changed. Never throws:
     * the message is saved, and the recipient finds it in the inbox anyway.
     */
    public function messageSaved(int $message_id, int $user_id): void
    {
        if ($this->topic === null) {
            return;
        }
        try {
            $now = ($this->now)();
            $actor = $this->store->actorToWake($message_id, $user_id, $now->modify('-1 hour'), self::MOST_PER_HOUR);
            if ($actor === null) {
                return;
            }
            // Before the post, so a slow or failing ntfy counts towards the cap.
            $this->store->addPush($message_id, $actor['aiu_id'], $now);
            ($this->post)($this->topic->of($actor['aiu_id'], $actor['version']), (string) $message_id);
        } catch (\Throwable $e) {
            error_log("Inbox push of message {$message_id} failed: " . $e->getMessage());
        }
    }
}
