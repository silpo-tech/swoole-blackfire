<?php

declare(strict_types=1);

namespace SwooleBlackfire;

/**
 * Header carrying profiling results back to the Blackfire client.
 */
final class ResponseHeader
{
    public function __construct(
        public readonly string $name,
        public readonly string $value,
    ) {
    }
}
