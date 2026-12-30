<?php
declare(strict_types=1);
/**
 * Copyright © Upscale Software. All rights reserved.
 * See LICENSE.txt for license details.
 *
 * Based on upscale/swoole-reflection 3.2.0.
 */
namespace SilpoTech\Swoole\Blackfire\Tests\Integration\Http\Response;

use SilpoTech\Swoole\Blackfire\Http\Response\Observable;
use SilpoTech\Swoole\Blackfire\Http\Response\Proxy;

class ObservableTest extends ProxyTest
{
    protected function proxy(\Swoole\Http\Response $response): Proxy
    {
        return new Observable($response);
    }
    
    public function testOnHeadersSentBeforeEnd()
    {
        $this->spawn(fn () => $this->server(function (\Swoole\Http\Request $request, \Swoole\Http\Response $response) {
            $callback = function () use ($response) {
                $response->header('Content-Type', 'text/plain');
            };
            $response = $this->proxy($response);
            $response->onHeadersSentBefore($callback);
            $response->end('Test');
        }));

        $result = $this->curl('http://127.0.0.1:8080/');
        $this->assertStringStartsWith("HTTP/1.1 200 OK\r\n", $result);
        $this->assertStringContainsString("Content-Length: 4\r\n", $result);
        $this->assertStringContainsString("Content-Type: text/plain\r\n", $result);
        $this->assertStringEndsWith("\r\n\r\nTest", $result);
    }
    
    public function testOnHeadersSentBeforeWrite()
    {
        $this->spawn(fn () => $this->server(function (\Swoole\Http\Request $request, \Swoole\Http\Response $response) {
            $callback = function () use ($response) {
                $response->header('Content-Type', 'text/plain');
            };
            $response = $this->proxy($response);
            $response->onHeadersSentBefore($callback);
            $response->write('Test1');
            $response->write('Test2');
        }));

        $result = $this->curl('http://127.0.0.1:8080/');
        $this->assertStringStartsWith("HTTP/1.1 200 OK\r\n", $result);
        $this->assertStringContainsString("Content-Type: text/plain\r\n", $result);
        $this->assertStringEndsWith("\r\n\r\nTest1Test2", $result);
    }

    public function testOnHeadersSentBeforeSendfile()
    {
        $this->spawn(fn () => $this->server(function (\Swoole\Http\Request $request, \Swoole\Http\Response $response) {
            $callback = function () use ($response) {
                $response->header('Content-Type', 'text/csv');
            };
            $response = $this->proxy($response);
            $response->onHeadersSentBefore($callback);
            $response->sendfile(__DIR__ . '/../../../_files/fixture.txt');
        }));

        $result = $this->curl('http://127.0.0.1:8080/');
        $this->assertStringStartsWith("HTTP/1.1 200 OK\r\n", $result);
        $this->assertStringContainsString("Content-Type: text/csv\r\n", $result);
        $this->assertStringContainsString("Content-Length: 10\r\n\r\n", $result);
        $this->assertStringEndsWith("\r\n\r\n0123456789", $result);
    }

    public function testOnHeadersSentBeforeRedirect()
    {
        $this->spawn(fn () => $this->server(function (\Swoole\Http\Request $request, \Swoole\Http\Response $response) {
            $callback = function () use ($response) {
                $response->header('X-Observed', 'yes');
            };
            $response = $this->proxy($response);
            $response->onHeadersSentBefore($callback);
            $response->redirect('/target');
        }));

        $result = $this->curl('http://127.0.0.1:8080/');
        $this->assertStringStartsWith("HTTP/1.1 302 Found\r\n", $result);
        $this->assertStringContainsString("Location: /target\r\n", $result);
        $this->assertStringContainsString("X-Observed: yes\r\n", $result);
    }

    public function testOnBodyAppendEnd()
    {
        $this->spawn(fn () => $this->server(function (\Swoole\Http\Request $request, \Swoole\Http\Response $response) {
            $response = $this->proxy($response);
            $response->onBodyAppend(function (&$content) {
                $content .= "<!-- Served by worker {$this->server->worker_id} -->";
            });
            $response->end('Test');
        }));

        $result = $this->curl('http://127.0.0.1:8080/');
        $this->assertStringStartsWith("HTTP/1.1 200 OK\r\n", $result);
        $this->assertStringContainsString("Content-Length: 31\r\n", $result);
        $this->assertStringContainsString("Content-Type: text/html\r\n", $result);
        $this->assertStringEndsWith("\r\n\r\nTest<!-- Served by worker 0 -->", $result);
    }
    
    public function testOnBodyAppendWrite()
    {
        $this->spawn(fn () => $this->server(function (\Swoole\Http\Request $request, \Swoole\Http\Response $response) {
            $response = $this->proxy($response);
            $response->onBodyAppend(function (&$content) {
                $content = "<!-- $content -->";
            });
            $response->write('Test1');
            $response->write('Test2');
        }));

        $result = $this->curl('http://127.0.0.1:8080/');
        $this->assertStringStartsWith("HTTP/1.1 200 OK\r\n", $result);
        $this->assertStringContainsString("Content-Type: text/html\r\n", $result);
        $this->assertStringEndsWith("\r\n\r\n<!-- Test1 --><!-- Test2 -->", $result);
    }
}