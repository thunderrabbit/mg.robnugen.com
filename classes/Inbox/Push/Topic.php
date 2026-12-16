<?php

declare(strict_types=1);

namespace Inbox\Push;

/**
 * The ntfy topic an actor listens on, worked out from the inbox_push_secret
 * setting and never stored. Whoever knows a topic can listen to it and post
 * to it, so it is a secret: never log it or show it on a page.
 */
final readonly class Topic
{
    public function __construct(#[\SensitiveParameter] private string $secret)
    {
        if ($secret === '') {
            throw new \InvalidArgumentException('A topic needs the inbox_push_secret setting.');
        }
    }

    /**
     * 40 hex characters. A higher version gives the actor a new topic.
     */
    public function of(int $aiu_id, int $version): string
    {
        return substr(hash_hmac('sha256', "push:{$aiu_id}:{$version}", $this->secret), 0, 40);
    }
}
