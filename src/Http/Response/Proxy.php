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
 * Response delegating all calls to a given response
 *
 * The proxy is not initialized natively, so every public method of the parent class must be delegated.
 * Signatures are compatible with every supported version of Swoole and Open Swoole:
 * parameters differing between versions are variadic, return types are the narrowest common ones.
 *
 * @internal
 */
class Proxy extends \Swoole\Http\Response
{
    protected \Swoole\Http\Response $subject;

    public function __construct(\Swoole\Http\Response $subject)
    {
        $this->subject = $subject;
        $this->fd = $subject->fd;
    }

    public function end(?string $content = null): bool
    {
        return $this->subject->end($content);
    }

    public function write(string $content): bool
    {
        return $this->subject->write($content);
    }

    public function header(string $key, mixed $value, bool $format = true): bool
    {
        $result = $this->subject->header($key, $value, $format);
        $this->syncHeaders();
        return $result;
    }

    public function setHeader(string $key, mixed $value, bool $format = true): bool
    {
        $result = $this->subject->setHeader($key, $value, $format);
        $this->syncHeaders();
        return $result;
    }

    public function cookie(...$args): bool
    {
        $result = $this->subject->cookie(...$args);
        $this->syncHeaders();
        return $result;
    }

    public function setCookie(...$args): bool
    {
        $result = $this->subject->setCookie(...$args);
        $this->syncHeaders();
        return $result;
    }

    public function rawcookie(...$args): bool
    {
        $result = $this->subject->rawcookie(...$args);
        $this->syncHeaders();
        return $result;
    }

    /**
     * Swoole 6+
     */
    public function setRawCookie(...$args): bool
    {
        $result = $this->subject->setRawCookie(...$args);
        $this->syncHeaders();
        return $result;
    }

    public function status(int $code, string $reason = ''): bool
    {
        return $this->subject->status($code, $reason);
    }

    public function setStatusCode(int $code, string $reason = ''): bool
    {
        return $this->subject->setStatusCode($code, $reason);
    }

    public function sendfile(...$args): bool
    {
        return $this->subject->sendfile(...$args);
    }

    /**
     * Open Swoole declares ?bool, Swoole declares bool: null is normalized to false
     */
    public function redirect(string $location, int $code = 302): bool
    {
        return (bool)$this->subject->redirect($location, $code);
    }

    public function initHeader(): bool
    {
        $result = $this->subject->initHeader();
        $this->syncHeaders();
        return $result;
    }

    public function isWritable(): bool
    {
        return $this->subject->isWritable();
    }

    public function detach(): bool
    {
        return $this->subject->detach();
    }

    public function trailer(string $key, ?string $value): bool
    {
        return $this->subject->trailer($key, $value);
    }

    public function ping(...$args): bool
    {
        return $this->subject->ping(...$args);
    }

    public function goaway(...$args): bool
    {
        return $this->subject->goaway(...$args);
    }

    public function upgrade(): bool
    {
        return $this->subject->upgrade();
    }

    public function push(...$args): bool
    {
        return $this->subject->push(...$args);
    }

    public function recv(float $timeout = 0): \Swoole\WebSocket\Frame|string|false
    {
        $result = $this->subject->recv($timeout);
        return $result === true ? false : $result;
    }

    public function close(): bool
    {
        return $this->subject->close();
    }

    /**
     * Swoole 6.1+
     */
    public function disconnect(...$args): bool
    {
        return $this->subject->disconnect(...$args);
    }

    /**
     * Swoole 6.3+
     */
    public function sendStaticFile(...$args): void
    {
        $this->subject->sendStaticFile(...$args);
    }

    /**
     * Swoole 6.3+
     */
    public function sendHttp2Response(...$args): void
    {
        $this->subject->sendHttp2Response(...$args);
    }

    /**
     * Swoole 6.3+
     */
    public function sendHttp2File(...$args): void
    {
        $this->subject->sendHttp2File(...$args);
    }

    /**
     * Mirror headers and cookies of the subject, as read by observers and by the original response API
     */
    protected function syncHeaders(): void
    {
        $this->header = $this->subject->header;
        $this->cookie = $this->subject->cookie;
    }
}
