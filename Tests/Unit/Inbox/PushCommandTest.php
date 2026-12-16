<?php

declare(strict_types=1);

namespace Tests\Unit\Inbox;

use Codeception\Test\Unit;
use Inbox\Push\PushCommand;
use Inbox\Push\PushStore;
use Inbox\Push\Topic;

/**
 * tools/inbox_push.php: switching push on and off for an actor of PushSchema.
 */
class PushCommandTest extends Unit
{
    private \Pdo\Sqlite $pdo;
    private Topic $topic;

    protected function _before(): void
    {
        $this->pdo = PushSchema::create();
        $this->topic = new Topic('a secret that is only for this test');
    }

    /** @return array{int, string} exit code and what it printed */
    private function runCommand(string ...$args): array
    {
        return new PushCommand(new PushStore($this->pdo), $this->topic)->run(array_values($args));
    }

    public function testOnPrintsOnlyTheTopicAndKeepsItTheNextTime(): void
    {
        $this->assertSame([0, $this->topic->of(12, 1)], $this->runCommand('on', '12'));
        $this->assertSame([0, $this->topic->of(12, 1)], $this->runCommand('on', '12'));
    }

    public function testOffThenOnGoesBackToTheSameTopic(): void
    {
        $this->assertSame([0, 'Push is off for Helper (11).'], $this->runCommand('off', '11'));
        $this->assertNull(new PushStore($this->pdo)->topicVersion(11));
        $this->assertSame([0, $this->topic->of(11, 1)], $this->runCommand('on', '11'));
    }

    public function testNewTopicReplacesTheOldOneForGood(): void
    {
        $this->assertSame([0, $this->topic->of(11, 2)], $this->runCommand('new-topic', '11'));
        $this->runCommand('off', '11');
        $this->assertSame([0, $this->topic->of(11, 2)], $this->runCommand('on', '11'));
    }

    public function testAnActorThatDoesNotExistIsRefused(): void
    {
        $this->assertSame([1, 'There is no actor 99.'], $this->runCommand('on', '99'));
    }

    public function testBadArgumentsShowTheUsage(): void
    {
        foreach ([[], ['on'], ['on', 'x'], ['on', '0'], ['sing', '11'], ['on', '11', '12']] as $args) {
            [$exit, $text] = $this->runCommand(...$args);
            $this->assertSame(2, $exit);
            $this->assertStringContainsString('usage:', $text);
        }
    }
}
