<?php
declare(strict_types=1);
/**
 * Copyright © Upscale Software. All rights reserved.
 * See LICENSE.txt for license details.
 *
 * Based on upscale/swoole-reflection 3.2.0.
 */
namespace SilpoTech\Swoole\Blackfire\Tests\Integration\Http;

use SilpoTech\Swoole\Blackfire\Http\Server;

class ServerTest extends \PHPUnit\Framework\TestCase
{
    protected \Swoole\Http\Server $server;

    protected Server $subject;

    protected function setUp(): void
    {
        $this->server = new \Swoole\Http\Server('127.0.0.1', 8080);
        $this->subject = new Server($this->server);
    }

    public function __invoke(\Swoole\Http\Request $request, \Swoole\Http\Response $response)
    {
        $this->fail('Unexpected invocation');
    }

    public function testGetMiddlewareException()
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('Server middleware has not been detected');

        $this->subject->getMiddleware();
    }

    public function testGetMiddlewareClosure()
    {
        $middleware = function (\Swoole\Http\Request $request, \Swoole\Http\Response $response) {
            $this->__invoke($request, $response);
        };
        $this->server->on('request', $middleware);
        $this->assertSame($middleware, $this->subject->getMiddleware());
    }

    public function testGetMiddlewareInvokable()
    {
        $this->server->on('request', $this);
        $this->assertSame($this, $this->subject->getMiddleware());
    }

    public function testGetMiddlewareCallback()
    {
        $middleware = [$this, '__invoke']; 
        $this->server->on('request', $middleware);
        $this->assertSame($middleware, $this->subject->getMiddleware());
    }
    
    public function testSetMiddlewareOverride()
    {
        $this->subject->setMiddleware($this);
        $this->assertSame($this, $this->subject->getMiddleware());
        
        $middleware = [$this, '__invoke']; 
        $this->subject->setMiddleware($middleware);
        $this->assertSame($middleware, $this->subject->getMiddleware());
    }
    
    public function testGetPrimaryPort()
    {
        $port = $this->subject->getPrimaryPort();
        $this->assertInstanceOf(\Swoole\Server\Port::class, $port);
        $this->assertEquals('127.0.0.1', $port->host);
        $this->assertEquals(8080, $port->port);
    }
}