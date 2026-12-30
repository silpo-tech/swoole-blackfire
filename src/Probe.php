<?php

declare(strict_types=1);

namespace SwooleBlackfire;

/**
 * Profiling session of a single request.
 *
 * Mirrors the subset of \BlackfireProbe used by the profiler, so the profiler logic can be tested without the extension.
 */
interface Probe
{
    public function enable(): bool;

    public function close(): bool;

    /**
     * Probe response line in the "Name: value" format, e.g. "Blackfire-Response: ..."
     */
    public function getResponseLine(): string;
}
