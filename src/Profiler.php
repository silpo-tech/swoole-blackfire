<?php

declare(strict_types=1);

namespace SwooleBlackfire;

/**
 * Blackfire profiler for long-running HTTP servers (Swoole, Open Swoole and alike).
 *
 * The profiler does not hook into the server: call start() before handling a request, then stop() the returned
 * session before sending response headers and add the returned header to the response.
 *
 * One instance profiles at most one request at a time. The Blackfire probe profiles the whole process, so in
 * coroutine mode concurrent requests of the same worker are included in the profile.
 */
final class Profiler
{
    /**
     * Request header sent by Blackfire clients (blackfire curl, browser extension) to trigger profiling
     */
    public const QUERY_HEADER = 'x-blackfire-query';

    /**
     * @var \Closure(string): Probe|null
     */
    private ?\Closure $probeFactory;

    private bool $isBusy = false;

    /**
     * @param (callable(string): Probe)|null $probeFactory Creates a probe for a given query; uses the extension by default
     */
    public function __construct(?callable $probeFactory = null)
    {
        $this->probeFactory = $probeFactory !== null ? $probeFactory(...) : null;
    }

    /**
     * Whether the Blackfire extension required for the default probe is loaded
     */
    public static function isAvailable(): bool
    {
        return \extension_loaded('blackfire');
    }

    /**
     * Start profiling a request carrying a given Blackfire query
     *
     * @param string|null $query Value of the X-Blackfire-Query request header
     * @return ProfilingSession|null Null when profiling has not started: no query, no extension or another request
     *                               is being profiled
     * @throws \RuntimeException When the probe cannot be enabled
     */
    public function start(?string $query): ?ProfilingSession
    {
        if ($this->isBusy || $query === null || $query === '') {
            return null;
        }
        if ($this->probeFactory === null && !self::isAvailable()) {
            return null;
        }

        $probe = $this->probeFactory !== null
            ? ($this->probeFactory)($query)
            : new ExtensionProbe($query);

        if (!$probe->enable()) {
            throw new \RuntimeException('Cannot enable Blackfire profiler.');
        }

        $this->isBusy = true;

        return new ProfilingSession($probe, function (): void {
            $this->isBusy = false;
        });
    }

    /**
     * Whether a request is being profiled
     */
    public function isProfiling(): bool
    {
        return $this->isBusy;
    }
}
