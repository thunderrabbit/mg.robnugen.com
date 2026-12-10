<?php

declare(strict_types=1);

namespace Inventory\Fs;

/**
 * One stored answer of an FS server's facts key, read back from fs_sweeps
 * for the FS steps to judge. An empty fact means the server could not tell.
 */
final readonly class Answer
{
    /**
     * @param string $answeredAtUtc YYYY-MM-DD HH:MM:SS, the server's clock
     * @param array<string, string> $facts
     */
    public function __construct(public string $answeredAtUtc, public array $facts)
    {
    }

    /**
     * Null when facts_json is not a flat object of name => string, which
     * the importer never writes.
     */
    public static function fromStored(string $answeredAtUtc, string $factsJson): ?self
    {
        $decoded = json_decode($factsJson, true);
        if (!is_array($decoded)) {
            return null;
        }
        $facts = [];
        foreach ($decoded as $name => $value) {
            if (!is_string($name) || !is_string($value)) {
                return null;
            }
            $facts[$name] = $value;
        }
        return new self($answeredAtUtc, $facts);
    }
}
