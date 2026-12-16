<?php

declare(strict_types=1);

namespace Tests\Unit\Inbox;

use Codeception\Test\Unit;
use Inbox\Push\Topic;

class TopicTest extends Unit
{
    private const string SECRET = 'a secret that is only for this test';

    public function testIsTheSameEveryTimeAndFitsNtfyAndTheListener(): void
    {
        $topic = new Topic(self::SECRET)->of(35, 1);
        $this->assertSame($topic, new Topic(self::SECRET)->of(35, 1));
        // What tools/inbox-push/listen.py accepts; ntfy allows up to 64.
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{32,64}$/', $topic);
    }

    public function testDiffersByActorVersionAndSecret(): void
    {
        $topics = [
            new Topic(self::SECRET)->of(35, 1),
            new Topic(self::SECRET)->of(35, 2),
            new Topic(self::SECRET)->of(3, 51),
            new Topic(self::SECRET)->of(80, 1),
            new Topic(self::SECRET . '!')->of(35, 1),
        ];
        $this->assertSame($topics, array_unique($topics));
    }

    public function testRefusesAnEmptySecret(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Topic('');
    }
}
