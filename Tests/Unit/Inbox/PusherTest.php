<?php

declare(strict_types=1);

namespace Tests\Unit\Inbox;

use Codeception\Test\Unit;
use Inbox\Push\Pusher;
use Inbox\Push\PushStore;
use Inbox\Push\Topic;

/**
 * Which saved messages push, to whom, and that a push never stops a send.
 * The actors are in PushSchema.
 */
class PusherTest extends Unit
{
    private \Pdo\Sqlite $pdo;
    private Topic $topic;
    private \DateTimeImmutable $now;

    /** @var list<array{string, string}> topic and body of each push */
    private array $sent = [];

    protected function _before(): void
    {
        $this->pdo = PushSchema::create();
        $this->topic = new Topic('a secret that is only for this test');
        $this->now = new \DateTimeImmutable('2026-06-15 12:00:00', new \DateTimeZone('UTC'));
        $this->sent = [];
    }

    private function pusher(?\Closure $post = null): Pusher
    {
        return new Pusher(
            new PushStore($this->pdo),
            $this->topic,
            $post ?? function (string $topic, string $body): void {
                $this->sent[] = [$topic, $body];
            },
            fn (): \DateTimeImmutable => $this->now,
        );
    }

    private function message(
        int $message_id,
        ?int $recipient = 11,
        ?int $sender = 10,
        int $user_id = 1,
        ?string $show_date = null,
    ): void {
        $this->pdo->prepare(
            'INSERT INTO agent_inbox (message_id, user_id, sender_aiu, recipient_aiu, show_date) VALUES (?, ?, ?, ?, ?)'
        )->execute([$message_id, $user_id, $sender, $recipient, $show_date]);
    }

    public function testTheRecipientIsSentTheMessageNumberAndNothingElse(): void
    {
        $this->message(4312);
        $this->pusher()->messageSaved(4312, 1);
        $this->assertSame([[$this->topic->of(11, 1), '4312']], $this->sent);
    }

    public function testAMessageFromAPageWithNoSenderPushes(): void
    {
        $this->message(1, sender: null);
        $this->pusher()->messageSaved(1, 1);
        $this->assertCount(1, $this->sent);
    }

    public function testABroadcastNeverPushes(): void
    {
        $this->message(1, recipient: null);
        $this->pusher()->messageSaved(1, 1);
        $this->assertSame([], $this->sent);
    }

    public function testAnActorWithoutPushIsNotPushed(): void
    {
        $this->message(1, recipient: 12);
        $this->pusher()->messageSaved(1, 1);
        $this->pdo->exec('UPDATE inbox_push_actors SET is_on = 0 WHERE push_actor_aiu_id = 11');
        $this->message(2);
        $this->pusher()->messageSaved(2, 1);
        $this->assertSame([], $this->sent);
    }

    public function testAnActorOfAnotherAccountIsNeverWoken(): void
    {
        $this->message(1, recipient: 20);
        $this->pusher()->messageSaved(1, 1);
        $this->assertSame([], $this->sent);
    }

    public function testAMessageOfAnotherAccountIsNotPushed(): void
    {
        $this->message(1);
        $this->pusher()->messageSaved(1, 2);
        $this->assertSame([], $this->sent);
    }

    public function testAMessageToOneselfDoesNotPush(): void
    {
        $this->message(1, sender: 11);
        $this->pusher()->messageSaved(1, 1);
        $this->assertSame([], $this->sent);
    }

    public function testAMessageTheInboxStillHidesDoesNotPush(): void
    {
        $this->message(1, show_date: '2026-07-01');
        $this->message(2, show_date: '2026-06-01');
        $this->pusher()->messageSaved(1, 1);
        $this->pusher()->messageSaved(2, 1);
        $this->assertSame(['2'], array_column($this->sent, 1));
    }

    public function testADoneOrArchivedMessageDoesNotPush(): void
    {
        $this->message(1);
        $this->message(2);
        $this->pdo->exec("UPDATE agent_inbox SET done_at = '2026-06-15' WHERE message_id = 1");
        $this->pdo->exec("UPDATE agent_inbox SET archived_at = '2026-06-15' WHERE message_id = 2");
        $this->pusher()->messageSaved(1, 1);
        $this->pusher()->messageSaved(2, 1);
        $this->assertSame([], $this->sent);
    }

    public function testSavingAgainPushesOnlyToANewRecipient(): void
    {
        $this->pdo->exec('INSERT INTO inbox_push_actors (push_actor_aiu_id) VALUES (12)');
        $this->message(1);
        $this->pusher()->messageSaved(1, 1);
        $this->pusher()->messageSaved(1, 1);
        $this->assertCount(1, $this->sent);

        $this->pdo->exec('UPDATE agent_inbox SET recipient_aiu = 12 WHERE message_id = 1');
        $this->pusher()->messageSaved(1, 1);
        $this->assertSame($this->topic->of(12, 1), $this->sent[1][0]);
    }

    public function testThirtyPushesInAnyHourAreTheMost(): void
    {
        for ($id = 1; $id <= 31; $id++) {
            $this->message($id);
            $this->pusher()->messageSaved($id, 1);
        }
        $this->assertCount(30, $this->sent);

        $this->now = $this->now->modify('+61 minutes');
        $this->message(32);
        $this->pusher()->messageSaved(32, 1);
        $this->assertSame('32', $this->sent[30][1]);
    }

    public function testOneActorsPushesDoNotUseUpAnothers(): void
    {
        $this->pdo->exec('INSERT INTO inbox_push_actors (push_actor_aiu_id) VALUES (12)');
        for ($id = 1; $id <= 30; $id++) {
            $this->message($id);
            $this->pusher()->messageSaved($id, 1);
        }
        $this->message(31, recipient: 12);
        $this->pusher()->messageSaved(31, 1);
        $this->assertCount(31, $this->sent);
    }

    public function testAFailureIsLoggedWithoutTheTopicAndNotThrown(): void
    {
        $log = (string) tempnam(sys_get_temp_dir(), 'push');
        $before = ini_set('error_log', $log);
        try {
            $this->message(1);
            $this->pusher(static fn (string $topic) => throw new \RuntimeException('no answer'))->messageSaved(1, 1);
            $this->pdo->exec('DROP TABLE inbox_push_actors');
            $this->pusher()->messageSaved(1, 1);
            $logged = (string) file_get_contents($log);
        } finally {
            ini_set('error_log', (string) $before);
            unlink($log);
        }
        $this->assertStringContainsString('Inbox push of message 1 failed: no answer', $logged);
        $this->assertStringContainsString('inbox_push_actors', $logged);
        $this->assertStringNotContainsString($this->topic->of(11, 1), $logged);
    }

    public function testWithoutASecretPushIsOff(): void
    {
        $this->message(1);
        $pusher = Pusher::forConfig(\Tests\Unit\TestSettings::at('/r'), $this->pdo);
        $pusher->messageSaved(1, 1);
        $pushes = $this->pdo->prepare('SELECT COUNT(*) FROM inbox_pushes');
        $pushes->execute();
        $this->assertSame(0, \Field::toInt($pushes->fetchColumn()));
    }
}
