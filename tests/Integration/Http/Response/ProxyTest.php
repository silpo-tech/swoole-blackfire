<?php
declare(strict_types=1);
/**
 * Copyright © Upscale Software. All rights reserved.
 * See LICENSE.txt for license details.
 *
 * Based on upscale/swoole-reflection 3.2.0.
 */
namespace SilpoTech\Swoole\Blackfire\Tests\Integration\Http\Response;

use SilpoTech\Swoole\Blackfire\Http\Response\Proxy;
use SilpoTech\Swoole\Blackfire\Tests\TestCase;

class ProxyTest extends TestCase
{
    /**
     * Server running the test, set in the server child process only
     */
    protected ?\Swoole\Http\Server $server = null;

    /**
     * Build the test server; called in the server child process
     */
    protected function server(callable $handler): \Swoole\Http\Server
    {
        $server = $this->server = new \Swoole\Http\Server('127.0.0.1', 8080);
        $server->set([
            'log_file' => '/dev/null',
            'log_level' => 4,
            'worker_num' => 1,
        ]);
        $server->on('request', $handler);
        return $server;
    }

    protected function proxy(\Swoole\Http\Response $response): Proxy
    {
        return new Proxy($response);
    }

    public function testEnd()
    {
        $this->spawn(fn () => $this->server(function (\Swoole\Http\Request $request, \Swoole\Http\Response $response) {
            $response = $this->proxy($response);
            $response->end();
        }));

        $result = $this->curl('http://127.0.0.1:8080/');
        $this->assertStringStartsWith("HTTP/1.1 200 OK\r\n", $result);
        $this->assertStringContainsString("Content-Length: 0\r\n\r\n", $result);
    }

    public function testEndContent()
    {
        $this->spawn(fn () => $this->server(function (\Swoole\Http\Request $request, \Swoole\Http\Response $response) {
            $response = $this->proxy($response);
            $response->end('Test');
        }));
        
        $result = $this->curl('http://127.0.0.1:8080/');
        $this->assertStringStartsWith("HTTP/1.1 200 OK\r\n", $result);
        $this->assertStringContainsString("Content-Type: text/html\r\n", $result);
        $this->assertStringContainsString("Content-Length: 4\r\n", $result);
        $this->assertStringEndsWith("\r\n\r\nTest", $result);
    }

    public function testWriteContent()
    {
        $this->spawn(fn () => $this->server(function (\Swoole\Http\Request $request, \Swoole\Http\Response $response) {
            $response = $this->proxy($response);
            $response->write('Test1');
            $response->write('Test2');
        }));
        
        $result = $this->curl('http://127.0.0.1:8080/');
        $this->assertStringStartsWith("HTTP/1.1 200 OK\r\n", $result);
        $this->assertStringContainsString("Content-Type: text/html\r\n", $result);
        $this->assertStringEndsWith("\r\n\r\nTest1Test2", $result);
    }

    public function testHeader()
    {
        $this->spawn(fn () => $this->server(function (\Swoole\Http\Request $request, \Swoole\Http\Response $response) {
            $response = $this->proxy($response);
            $response->header('Content-Type', 'text/plain');
            $response->end();
        }));
        
        $result = $this->curl('http://127.0.0.1:8080/');
        $this->assertStringStartsWith("HTTP/1.1 200 OK\r\n", $result);
        $this->assertStringContainsString("Content-Type: text/plain\r\n", $result);
    }

    public function testHeaderUcwords()
    {
        $this->spawn(fn () => $this->server(function (\Swoole\Http\Request $request, \Swoole\Http\Response $response) {
            $response = $this->proxy($response);
            $response->header('content-type', 'text/plain', true);
            $response->end();
        }));
        
        $result = $this->curl('http://127.0.0.1:8080/');
        $this->assertStringStartsWith("HTTP/1.1 200 OK\r\n", $result);
        $this->assertStringContainsString("Content-Type: text/plain\r\n", $result);
    }

    public function testCookie()
    {
        $this->spawn(fn () => $this->server(function (\Swoole\Http\Request $request, \Swoole\Http\Response $response) {
            $response = $this->proxy($response);
            $response->cookie('SID', 'test+123');
            $response->end();
        }));
        
        $result = $this->curl('http://127.0.0.1:8080/');
        $this->assertStringStartsWith("HTTP/1.1 200 OK\r\n", $result);
        $this->assertStringContainsString("Set-Cookie: SID=test%2B123\r\n", $result);
    }

    public function testRawCookie()
    {
        $this->spawn(fn () => $this->server(function (\Swoole\Http\Request $request, \Swoole\Http\Response $response) {
            $response = $this->proxy($response);
            $response->rawcookie('SID', 'test+123');
            $response->end();
        }));
        
        $result = $this->curl('http://127.0.0.1:8080/');
        $this->assertStringStartsWith("HTTP/1.1 200 OK\r\n", $result);
        $this->assertStringContainsString("Set-Cookie: SID=test+123\r\n", $result);
    }

    public function testStatus()
    {
        $this->spawn(fn () => $this->server(function (\Swoole\Http\Request $request, \Swoole\Http\Response $response) {
            $response = $this->proxy($response);
            $response->status(404);
            $response->end();
        }));
        
        $result = $this->curl('http://127.0.0.1:8080/');
        $this->assertStringStartsWith("HTTP/1.1 404 Not Found\r\n", $result);
    }

    public function testStatusReason()
    {
        $this->spawn(fn () => $this->server(function (\Swoole\Http\Request $request, \Swoole\Http\Response $response) {
            $response = $this->proxy($response);
            $response->status(404, 'Missing');
            $response->end();
        }));
        
        $result = $this->curl('http://127.0.0.1:8080/');
        $this->assertStringStartsWith("HTTP/1.1 404 Missing\r\n", $result);
    }

    public function testSendfile()
    {
        $this->spawn(fn () => $this->server(function (\Swoole\Http\Request $request, \Swoole\Http\Response $response) {
            $response = $this->proxy($response);
            $response->sendfile(__DIR__ . '/../../../_files/fixture.txt');
        }));
        
        $result = $this->curl('http://127.0.0.1:8080/');
        $this->assertStringStartsWith("HTTP/1.1 200 OK\r\n", $result);
        $this->assertStringContainsString("Content-Length: 10\r\n\r\n", $result);
        $this->assertStringEndsWith("\r\n\r\n0123456789", $result);
    }

    public function testSendfileOffset()
    {
        $this->spawn(fn () => $this->server(function (\Swoole\Http\Request $request, \Swoole\Http\Response $response) {
            $response = $this->proxy($response);
            $response->sendfile(__DIR__ . '/../../../_files/fixture.txt', 4);
        }));
        
        $result = $this->curl('http://127.0.0.1:8080/');
        $this->assertStringStartsWith("HTTP/1.1 200 OK\r\n", $result);
        $this->assertStringContainsString("Content-Length: 6\r\n\r\n", $result);
        $this->assertStringEndsWith("\r\n\r\n456789", $result);
    }

    public function testSendfileOffsetLength()
    {
        $this->spawn(fn () => $this->server(function (\Swoole\Http\Request $request, \Swoole\Http\Response $response) {
            $response = $this->proxy($response);
            $response->sendfile(__DIR__ . '/../../../_files/fixture.txt', 4, 3);
        }));
        
        $result = $this->curl('http://127.0.0.1:8080/');
        $this->assertStringStartsWith("HTTP/1.1 200 OK\r\n", $result);
        $this->assertStringContainsString("Content-Length: 3\r\n\r\n", $result);
        $this->assertStringEndsWith("\r\n\r\n456", $result);
    }

    public function testSetHeader()
    {
        $this->spawn(fn () => $this->server(function (\Swoole\Http\Request $request, \Swoole\Http\Response $response) {
            $response = $this->proxy($response);
            $response->setHeader('Content-Type', 'text/plain');
            $response->end();
        }));

        $result = $this->curl('http://127.0.0.1:8080/');
        $this->assertStringStartsWith("HTTP/1.1 200 OK\r\n", $result);
        $this->assertStringContainsString("Content-Type: text/plain\r\n", $result);
    }

    public function testSetCookie()
    {
        $this->spawn(fn () => $this->server(function (\Swoole\Http\Request $request, \Swoole\Http\Response $response) {
            $response = $this->proxy($response);
            $response->setCookie('SID', 'test+123');
            $response->end();
        }));

        $result = $this->curl('http://127.0.0.1:8080/');
        $this->assertStringStartsWith("HTTP/1.1 200 OK\r\n", $result);
        $this->assertStringContainsString("Set-Cookie: SID=test%2B123\r\n", $result);
    }

    public function testSetStatusCode()
    {
        $this->spawn(fn () => $this->server(function (\Swoole\Http\Request $request, \Swoole\Http\Response $response) {
            $response = $this->proxy($response);
            $response->setStatusCode(404, 'Missing');
            $response->end();
        }));

        $result = $this->curl('http://127.0.0.1:8080/');
        $this->assertStringStartsWith("HTTP/1.1 404 Missing\r\n", $result);
    }

    public function testRedirect()
    {
        $this->spawn(fn () => $this->server(function (\Swoole\Http\Request $request, \Swoole\Http\Response $response) {
            $response = $this->proxy($response);
            $response->redirect('/target', 301);
        }));

        $result = $this->curl('http://127.0.0.1:8080/');
        $this->assertStringStartsWith("HTTP/1.1 301 Moved Permanently\r\n", $result);
        $this->assertStringContainsString("Location: /target\r\n", $result);
    }

    public function testIsWritable()
    {
        $this->spawn(fn () => $this->server(function (\Swoole\Http\Request $request, \Swoole\Http\Response $response) {
            $response = $this->proxy($response);
            $response->end(var_export($response->isWritable(), true));
        }));

        $result = $this->curl('http://127.0.0.1:8080/');
        $this->assertStringStartsWith("HTTP/1.1 200 OK\r\n", $result);
        $this->assertStringEndsWith("\r\n\r\ntrue", $result);
    }
}
