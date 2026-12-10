<?php

declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Test\Unit;
use Inventory\Fs\Answer;

/**
 * Hermetic: reading a stored FS facts answer back, with made-up facts.
 */
final class FsAnswerTest extends Unit
{
    public function testAStoredAnswerIsReadBackWithItsFacts(): void
    {
        $answer = Answer::fromStored('2026-01-02 03:04:05', '{"answered_at_utc":"2026-01-02T03:04:05Z","web_php":""}');

        $this->assertNotNull($answer);
        $this->assertSame('2026-01-02 03:04:05', $answer->answeredAtUtc);
        $this->assertSame(['answered_at_utc' => '2026-01-02T03:04:05Z', 'web_php' => ''], $answer->facts);
    }

    public function testAnythingButAFlatObjectOfStringsIsNoAnswer(): void
    {
        $this->assertNull(Answer::fromStored('2026-01-02 03:04:05', 'not json'));
        $this->assertNull(Answer::fromStored('2026-01-02 03:04:05', '"a string"'));
        $this->assertNull(Answer::fromStored('2026-01-02 03:04:05', '{"web_php":8}'));
        $this->assertNull(Answer::fromStored('2026-01-02 03:04:05', '["a","b"]'));
    }
}
