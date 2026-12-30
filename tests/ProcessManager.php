<?php
declare(strict_types=1);
/**
 * Copyright © Upscale Software. All rights reserved.
 * See LICENSE.txt for license details.
 *
 * Based on upscale/swoole-launchpad 2.2.0. The server is created by a factory in the child process: a process that
 * creates a server and starts it in a child process crashes with a segfault on exit on Open Swoole 26.
 */
namespace SilpoTech\Swoole\Blackfire\Tests;

class ProcessManager
{
    /**
     * Infinite amount of time
     */
    const TIME_INFINITY = 0;

    /**
     * Managed processes by PID
     *
     * @var \Swoole\Process[]
     */
    protected array $processes = [];

    /**
     * Launch a server built by a given factory in a child process and return its PID
     *
     * @param callable(): \Swoole\Server $factory
     * @param int $timeout Server startup timeout in seconds
     * @param int $lifetime Server process lifetime in seconds
     * @return int PID
     * @throws \RuntimeException
     */
    public function spawn(callable $factory, int $timeout = 10, int $lifetime = self::TIME_INFINITY): int
    {
        $semaphore = new \Swoole\Atomic();

        $process = new \Swoole\Process(function () use ($factory, $semaphore, $lifetime) {
            /** @var \Swoole\Server $server */
            $server = $factory();
            $server->on('WorkerStart', function (\Swoole\Server $server) use ($semaphore, $lifetime) {
                $semaphore->wakeup();
                if ($lifetime > 0) {
                    sleep($lifetime);
                    $server->shutdown();
                }
            });
            $server->start();
        });
        $pid = $process->start();

        if (!$semaphore->wait($timeout)) {
            \Swoole\Process::kill($pid);
            throw new \RuntimeException('Server startup timeout exceeded.');
        }

        $this->processes[$pid] = $process;

        return $pid;
    }

    /**
     * Terminate managed process identified by a given PID
     */
    public function kill(int $pid): void
    {
        if (isset($this->processes[$pid])) {
            unset($this->processes[$pid]);
            \Swoole\Process::kill($pid);
            \Swoole\Process::wait();
        }
    }
}
