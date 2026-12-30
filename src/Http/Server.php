<?php
declare(strict_types=1);
/**
 * Copyright © Upscale Software. All rights reserved.
 * See LICENSE.txt for license details.
 *
 * Based on upscale/swoole-reflection 3.2.0.
 */
namespace SilpoTech\Swoole\Blackfire\Http;

/**
 * Access to the request handler of an HTTP server
 *
 * @internal
 */
class Server
{
    protected \Swoole\Http\Server $server;

    public function __construct(\Swoole\Http\Server $server)
    {
        $this->server = $server;
    }

    /**
     * Retrieve a middleware handling requests of the server
     *
     * @throws \UnexpectedValueException
     */
    public function getMiddleware(): callable
    {
        $middleware = $this->server->getCallback('request')
            ?: $this->getPrimaryPort()->getCallback('request');
        if (!is_callable($middleware)) {
            throw new \UnexpectedValueException('Server middleware has not been detected.');
        }
        return $middleware;
    }

    /**
     * Assign a middleware handling requests of the server, overriding the existing one
     */
    public function setMiddleware(callable $middleware): void
    {
        $this->server->on('request', $middleware);
    }

    /**
     * Retrieve the primary port listened by the server
     *
     * @throws \UnexpectedValueException
     */
    public function getPrimaryPort(): \Swoole\Server\Port
    {
        foreach ((array)$this->server->ports as $port) {
            if ($port->host == $this->server->host && $port->port == $this->server->port) {
                return $port;
            }
        }
        throw new \UnexpectedValueException('Server port has not been identified.');
    }
}
