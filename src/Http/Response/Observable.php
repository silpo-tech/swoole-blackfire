<?php
declare(strict_types=1);
/**
 * Copyright © Upscale Software. All rights reserved.
 * See LICENSE.txt for license details.
 *
 * Based on upscale/swoole-reflection 3.2.0.
 */
namespace SilpoTech\Swoole\Blackfire\Http\Response;

/**
 * Response notifying observers before sending headers and upon appending body content
 *
 * @internal
 */
class Observable extends Proxy
{
    protected bool $isHeadersSent = false;
    
    /**
     * @var callable[]
     */
    protected array $headersSentObservers = [];

    /**
     * @var callable[]
     */
    protected array $bodyAppendObservers = [];

    public function end(?string $content = null): bool
    {
        $this->doHeadersSentBefore();
        $this->doBodyAppend($content);
        return parent::end($content);
    }

    public function write(string $content): bool
    {
        $this->doHeadersSentBefore();
        $this->doBodyAppend($content);
        return parent::write($content);
    }

    public function sendfile(...$args): bool
    {
        $this->doHeadersSentBefore();
        return parent::sendfile(...$args);
    }

    public function redirect(string $location, int $code = 302): bool
    {
        $this->doHeadersSentBefore();
        return parent::redirect($location, $code);
    }

    public function upgrade(): bool
    {
        $this->doHeadersSentBefore();
        return parent::upgrade();
    }

    public function sendStaticFile(...$args): void
    {
        $this->doHeadersSentBefore();
        parent::sendStaticFile(...$args);
    }

    public function sendHttp2Response(...$args): void
    {
        $this->doHeadersSentBefore();
        parent::sendHttp2Response(...$args);
    }

    public function sendHttp2File(...$args): void
    {
        $this->doHeadersSentBefore();
        parent::sendHttp2File(...$args);
    }

    /**
     * Subscribe a callback to be notified before sending headers
     */
    public function onHeadersSentBefore(callable $callback): void
    {
        $this->headersSentObservers[] = $callback;
    }

    /**
     * Subscribe a callback to be notified upon appending body content
     */
    public function onBodyAppend(callable $callback): void
    {
        $this->bodyAppendObservers[] = $callback;
    }

    /**
     * Notify registered header lifecycle observers
     */
    protected function doHeadersSentBefore(): void
    {
        if (!$this->isHeadersSent) {
            $this->isHeadersSent = true;
            foreach ($this->headersSentObservers as $callback) {
                $callback();
            }
        }
    }
    /**
     * Notify registered body lifecycle observers allowing them to modify content 
     */
    protected function doBodyAppend(?string &$content): void
    {
        if ($content !== null && strlen($content) > 0) {
            foreach ($this->bodyAppendObservers as $callback) {
                $callback($content);
            }
        }
    }
}
