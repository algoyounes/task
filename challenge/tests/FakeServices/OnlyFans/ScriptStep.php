<?php

declare(strict_types=1);

namespace Tests\FakeServices\OnlyFans;

use JsonSerializable;

class ScriptStep implements JsonSerializable
{
    public function __construct(
        private int $status = 200,
        private ?string $fixture = null,
        private ?int $revision = null,
        private int $delayMs = 0,
    ) {
    }

    public static function createFromArray(array $step): self
    {
        return new self($step['status'], $step['fixture'], $step['revision'], $step['delay_ms']);
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    public function getFixture(): ?string
    {
        return $this->fixture;
    }

    public function getRevision(): ?int
    {
        return $this->revision;
    }

    public function getDelayMs(): int
    {
        return $this->delayMs;
    }

    public function jsonSerialize(): array
    {
        return [
            'status' => $this->status,
            'fixture' => $this->fixture,
            'revision' => $this->revision,
            'delay_ms' => $this->delayMs,
        ];
    }
}
