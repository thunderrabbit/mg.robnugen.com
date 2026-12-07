<?php

declare(strict_types=1);

namespace Inventory\Fs;

use Inventory\Json;
use Inventory\SweepFormatException;

/**
 * One answer of an FS server's facts key, as tools/ec2-sweep/sweep_fs.sh
 * prints it: a flat JSON object of fact name => string, plus the ssh_alias
 * sweep_fs.sh adds. An empty string means the server could not tell. Reading
 * it is the only place the answer's shape is checked; the importer trusts a
 * payload that got this far.
 *
 * Which facts there are is the server script's business: mg keeps them all
 * and each FS step reads the ones it needs. Only answered_at_utc, the
 * server's clock as YYYY-MM-DDTHH:MM:SSZ, is required.
 */
final readonly class SweepPayload
{
    public const int MAX_FACTS = 100;
    public const int MAX_VALUE_LENGTH = 200;

    private const string NAME = '/\A[a-z][a-z0-9_]{0,63}\z/';
    private const string ANSWERED_AT = '/\A(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2}:\d{2})Z\z/';
    /** Fact names that look like secrets; the facts key prints none. */
    private const string SECRET_NAME = '/pass|secret|key|token|hash|salt|cookie|session|email|phone/i';

    /**
     * @param string $answeredAtUtc YYYY-MM-DD HH:MM:SS
     * @param array<string, string> $facts every fact but ssh_alias, answered_at_utc included
     */
    public function __construct(
        public string $sshAlias,
        public string $answeredAtUtc,
        public array $facts,
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $sshAlias = Json::str($data, 'ssh_alias');
        if ($sshAlias === '') {
            throw new SweepFormatException('ssh_alias: empty');
        }
        unset($data['ssh_alias']);
        if (count($data) > self::MAX_FACTS) {
            throw new SweepFormatException('more than ' . self::MAX_FACTS . ' facts');
        }

        $facts = [];
        foreach ($data as $name => $value) {
            $facts[self::name($name)] = self::value((string) $name, $value);
        }

        $answeredAt = Json::str($facts, 'answered_at_utc');
        if (preg_match(self::ANSWERED_AT, $answeredAt, $m) !== 1) {
            throw new SweepFormatException("answered_at_utc: \"{$answeredAt}\" is not a YYYY-MM-DDTHH:MM:SSZ time");
        }

        return new self($sshAlias, "{$m[1]} {$m[2]}", $facts);
    }

    private static function name(int|string $name): string
    {
        $name = (string) $name;
        if (preg_match(self::NAME, $name) !== 1) {
            throw new SweepFormatException("\"{$name}\" is not a fact name (lowercase letters, digits, _)");
        }
        if (preg_match(self::SECRET_NAME, $name) === 1) {
            throw new SweepFormatException("{$name}: an FS answer never carries a fact by that name");
        }
        return $name;
    }

    private static function value(string $name, mixed $value): string
    {
        if (!is_string($value)) {
            throw new SweepFormatException("{$name}: should be a string, got " . get_debug_type($value));
        }
        if (strlen($value) > self::MAX_VALUE_LENGTH) {
            throw new SweepFormatException("{$name}: longer than " . self::MAX_VALUE_LENGTH . ' bytes');
        }
        if (preg_match('/[\x00-\x1f\x7f]/', $value) === 1) {
            throw new SweepFormatException("{$name}: holds a control character");
        }
        return $value;
    }
}
