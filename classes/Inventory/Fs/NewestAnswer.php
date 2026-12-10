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
     * The sweep runs once a day, so one missed run is forgiven and two are
     * not.
     */
    public const int FRESH_SECONDS = 2 * 86400;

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
