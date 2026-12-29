<?php
declare(strict_types=1);
/**
 * Copyright © Upscale Software. All rights reserved.
 * See LICENSE.txt for license details.
 *
 * Copied from upscale/swoole-launchpad 2.2.0 (https://github.com/upscalesoftware/swoole-launchpad).
 */
namespace Upscale\Swoole\Blackfire\Tests;

class TestCase extends \PHPUnit\Framework\TestCase
{
    private ProcessManager $processManager;

    private array $processIds = [];

    protected function setUp(): void
    {
        $this->processManager = new ProcessManager();
    }

    protected function tearDown(): void
    {
        array_walk($this->processIds, [$this, 'kill']);
    }

    protected function spawn(\Swoole\Server $server, ...$args): int
    {
        $pid = $this->processManager->spawn($server, ...$args);
        $this->processIds[] = $pid;
        return $pid;
    }

    protected function kill(int $pid)
    {
        $this->processManager->kill($pid);
    }
}
