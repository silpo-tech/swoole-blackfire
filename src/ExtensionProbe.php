<?php

declare(strict_types=1);

namespace SwooleBlackfire;

/**
 * Probe backed by the Blackfire PHP extension.
 */
final class ExtensionProbe implements Probe
{
    private \BlackfireProbe $probe;

    /**
     * @param string $query Value of the X-Blackfire-Query request header
     */
    public function __construct(string $query)
    {
        $this->probe = new \BlackfireProbe($query);
    }

    public function enable(): bool
    {
        return $this->probe->enable();
    }

    public function close(): bool
    {
        return $this->probe->close();
    }

    public function getResponseLine(): string
    {
        return $this->probe->getResponseLine();
    }
}
