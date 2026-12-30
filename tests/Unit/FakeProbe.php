<?php

declare(strict_types=1);

namespace SwooleBlackfire\Tests\Unit;

use SwooleBlackfire\Probe;

final class FakeProbe implements Probe
{
    public int $enableCalls = 0;

    public int $closeCalls = 0;

    public function __construct(
        public readonly string $query,
        private readonly bool $enableResult = true,
        private readonly string $responseLine = 'Blackfire-Response: continue=false&signature=abc',
    ) {
    }

    public function enable(): bool
    {
        $this->enableCalls++;
        return $this->enableResult;
    }

    public function close(): bool
    {
        $this->closeCalls++;
        return true;
    }

    public function getResponseLine(): string
    {
        return $this->responseLine;
    }
}
