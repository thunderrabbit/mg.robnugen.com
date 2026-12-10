<?php

declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Test\Unit;
use Inventory\Fs\NewestAnswer;

/**
 * Hermetic: the newest fs_sweeps row of a server, with a made-up row.
 */
final class FsNewestAnswerTest extends Unit
{
    public function testAStoredRowKeepsItsAgeAndItsFacts(): void
    {
        $newest = NewestAnswer::fromStored('2026-01-02 03:04:05', '{"answered_at_utc":"2026-01-02T03:04:05Z"}', 90);

        $this->assertSame('2026-01-02 03:04:05', $newest->answeredAtUtc);
        $this->assertSame(90, $newest->ageSeconds);
        $this->assertSame(['answered_at_utc' => '2026-01-02T03:04:05Z'], $newest->answer?->facts);
    }

    public function testARowTheImporterWouldNeverWriteKeepsItsAgeButHasNoAnswer(): void
    {
        $newest = NewestAnswer::fromStored('2026-01-02 03:04:05', 'not json', 90);

        $this->assertSame(90, $newest->ageSeconds);
        $this->assertNull($newest->answer);
    }

    public function testItIsFreshForTwoDaysAndNoLonger(): void
    {
        $this->assertTrue(NewestAnswer::fromStored('2026-01-02 03:04:05', '{}', 2 * 86400)->isFresh());
        $this->assertFalse(NewestAnswer::fromStored('2026-01-02 03:04:05', '{}', 2 * 86400 + 1)->isFresh());
    }
}
