<?php

declare(strict_types=1);

namespace SwooleBlackfire;

/**
 * Profiling of a single request, returned by Profiler::start()
 *
 * Only the code that started profiling holds the session, so other requests cannot stop or abort it.
 */
final class ProfilingSession
{
    private ?Probe $probe;

    /**
     * @var \Closure(): void
     */
    private \Closure $onFinish;

    /**
     * @param \Closure(): void $onFinish Releases the profiler for the next request
     */
    public function __construct(Probe $probe, \Closure $onFinish)
    {
        $this->probe = $probe;
        $this->onFinish = $onFinish;
    }

    public function __destruct()
    {
        $this->abort();
    }

    public function isActive(): bool
    {
        return $this->probe !== null;
    }

    /**
     * Stop profiling and return the header to be added to the response
     *
     * Must be called before the response headers are sent.
     *
     * @return ResponseHeader|null Null when already finished or the probe returned no result
     */
    public function stop(): ?ResponseHeader
    {
        $probe = $this->finish();
        if ($probe === null) {
            return null;
        }

        $probe->close();

        $parts = explode(':', $probe->getResponseLine(), 2);
        if (count($parts) !== 2) {
            return null;
        }

        return new ResponseHeader(strtolower('x-' . trim($parts[0])), trim($parts[1]));
    }

    /**
     * Abort profiling without producing a response header
     *
     * Safe to call at any time, e.g. in a finally block.
     */
    public function abort(): void
    {
        $this->finish()?->close();
    }

    private function finish(): ?Probe
    {
        $probe = $this->probe;
        if ($probe !== null) {
            $this->probe = null;
            ($this->onFinish)();
        }
        return $probe;
    }
}
