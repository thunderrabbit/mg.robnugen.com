<?php

declare(strict_types=1);

namespace Inventory\Fs;

/**
 * The newest fs_sweeps row of one server, and how old it was when mg read
 * it. The age is counted by the database from the server's own clock
 * (answered_at_utc), so PHP's time zone never enters into it.
 */
final readonly class NewestAnswer
{
    /**
     * Five minutes while FS checks are still being added and the sweep runs
     * every two minutes: a step is then judged on what the server says now,
     * and two missed runs fail it. Once they run smoothly the sweep goes
     * back to daily and this to two days (Rob, 10 Dec 2026).
     */
    public const int FRESH_SECONDS = 5 * 60;
    public const string FRESH_WORDS = '5 minutes';

    /**
     * @param string $answeredAtUtc YYYY-MM-DD HH:MM:SS, the server's clock
     * @param ?Answer $answer null when the row is not one the importer writes
     */
    public function __construct(public string $answeredAtUtc, public ?Answer $answer, public int $ageSeconds)
    {
    }

    public static function fromStored(string $answeredAtUtc, string $factsJson, int $ageSeconds): self
    {
        return new self($answeredAtUtc, Answer::fromStored($answeredAtUtc, $factsJson), $ageSeconds);
    }

    public function isFresh(): bool
    {
        return $this->ageSeconds <= self::FRESH_SECONDS;
    }
}
