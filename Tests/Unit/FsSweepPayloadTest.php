<?php

declare(strict_types=1);

namespace Tests\Unit;

use Codeception\Test\Unit;
use Inventory\Fs\SweepPayload;
use Inventory\SweepFormatException;

/**
 * Hermetic: what mg accepts from tools/ec2-sweep/sweep_fs.sh and what it
 * refuses. The fixture is one made-up server's answer.
 */
final class FsSweepPayloadTest extends Unit
{
    /**
     * @param array<string, mixed> $overrides merged over the fixture
     * @return array<string, mixed>
     */
    private function answer(array $overrides = []): array
    {
        return array_replace([
            'answered_at_utc' => '2026-12-05T23:24:22Z',
            'web_php' => '8.1.2-1ubuntu2.29',
            'reboot_required' => 'yes',
            'imdsv2_required' => '',
            'ssh_alias' => 'example-fs',
        ], $overrides);
    }

    public function testAcceptsAWellFormedAnswer(): void
    {
        $payload = SweepPayload::fromArray($this->answer());

        $this->assertSame('example-fs', $payload->sshAlias);
        $this->assertSame('2026-12-05 23:24:22', $payload->answeredAtUtc);
        $this->assertSame([
            'answered_at_utc' => '2026-12-05T23:24:22Z',
            'web_php' => '8.1.2-1ubuntu2.29',
            'reboot_required' => 'yes',
            'imdsv2_required' => '',
        ], $payload->facts);
    }

    public function testRefusesAMissingAnsweredAt(): void
    {
        $data = $this->answer();
        unset($data['answered_at_utc']);
        $this->expectException(SweepFormatException::class);
        SweepPayload::fromArray($data);
    }

    public function testRefusesAnAnsweredAtInAnotherFormat(): void
    {
        $this->expectException(SweepFormatException::class);
        SweepPayload::fromArray($this->answer(['answered_at_utc' => '2026-12-05 23:24:22']));
    }

    public function testRefusesAMissingAlias(): void
    {
        $data = $this->answer();
        unset($data['ssh_alias']);
        $this->expectException(SweepFormatException::class);
        SweepPayload::fromArray($data);
    }

    public function testRefusesAnEmptyAlias(): void
    {
        $this->expectException(SweepFormatException::class);
        SweepPayload::fromArray($this->answer(['ssh_alias' => '']));
    }

    public function testRefusesAFactNamedLikeASecret(): void
    {
        $this->expectException(SweepFormatException::class);
        SweepPayload::fromArray($this->answer(['db_password' => 'x']));
    }

    public function testRefusesABadFactName(): void
    {
        $this->expectException(SweepFormatException::class);
        SweepPayload::fromArray($this->answer(['Web PHP' => '8.1']));
    }

    public function testRefusesANonStringValue(): void
    {
        $this->expectException(SweepFormatException::class);
        SweepPayload::fromArray($this->answer(['root_disk_used_bytes' => 7568646144]));
    }

    public function testRefusesALongValue(): void
    {
        $this->expectException(SweepFormatException::class);
        SweepPayload::fromArray($this->answer(['web_php' => str_repeat('a', SweepPayload::MAX_VALUE_LENGTH + 1)]));
    }

    public function testRefusesAControlCharacter(): void
    {
        $this->expectException(SweepFormatException::class);
        SweepPayload::fromArray($this->answer(['web_php' => "8.1\n2"]));
    }

    public function testRefusesTooManyFacts(): void
    {
        $many = [];
        for ($i = 0; $i < SweepPayload::MAX_FACTS; $i++) {
            $many["fact_{$i}"] = 'x';
        }
        $this->expectException(SweepFormatException::class);
        SweepPayload::fromArray($this->answer($many));
    }
}
