<?php
declare(strict_types=1);
/**
 * Copyright © Upscale Software. All rights reserved.
 * See LICENSE.txt for license details.
 *
 * Based on upscale/swoole-blackfire 4.3.0.
 */
namespace SilpoTech\Swoole\Blackfire\Tests\Integration;

use SilpoTech\Swoole\Blackfire\Profiler;
use SilpoTech\Swoole\Blackfire\Tests\TestCase;

class ProfilerTest extends TestCase
{
    private Profiler $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->subject = new Profiler();
    }

    /**
     * Build the test server; called in the server child process
     */
    private function server(callable $handler): \Swoole\Http\Server
    {
        $server = new \Swoole\Http\Server('127.0.0.1', 8080);
        $server->set([
            'log_file' => '/dev/null',
            'log_level' => 4,
            'worker_num' => 3,
            'dispatch_mode' => 1,
        ]);
        $server->on('request', $handler);
        return $server;
    }

    public function testInactive()
    {
        $this->spawn(fn () => $this->server(function ($request, $response) {
            $response->header('Content-Type', 'text/plain');
            $response->end(
                'CRC32: ' . hash_file('crc32b', __FILE__) . "\n" .
                'MD5:   ' . md5_file(__FILE__) . "\n" .
                'SHA1:  ' . sha1_file(__FILE__) . "\n"
            );
        }));

        $result = `blackfire curl http://127.0.0.1:8080/ 2>&1`;
        $this->assertStringContainsString('No probe response, Blackfire not properly installed', $result);
        $this->assertStringNotContainsString('Blackfire cURL completed', $result);
    }

    public function testInstrument()
    {
        $this->spawn(function () {
            $server = $this->server(function ($request, $response) {
                $response->header('Content-Type', 'text/plain');
                $response->end(
                    'CRC32: ' . hash_file('crc32b', __FILE__) . "\n" .
                    'MD5:   ' . md5_file(__FILE__) . "\n" .
                    'SHA1:  ' . sha1_file(__FILE__) . "\n"
                );
            });
            $this->subject->instrument($server);
            return $server;
        });

        $result = `blackfire curl http://127.0.0.1:8080/ 2>&1`;
        $this->assertStringContainsString('Blackfire cURL completed', $result);
    }

    public function testInspect()
    {
        $this->spawn(fn () => $this->server(function ($request, $response) {
            $response->header('Content-Type', 'text/plain');

            $this->subject->inspect($request, $response, function ($request, $response) {
                $response->write('CRC32: ' . hash_file('crc32b', __FILE__) . "\n");
            });

            $response->write('MD5:   ' . md5_file(__FILE__) . "\n");
            $response->write('SHA1:  ' . sha1_file(__FILE__) . "\n");
        }));

        $result = `blackfire curl http://127.0.0.1:8080/ 2>&1`;
        $this->assertStringContainsString('Blackfire cURL completed', $result);
    }

    public function testStartStop()
    {
        $this->spawn(fn () => $this->server(function ($request, $response) {
            $response->header('Content-Type', 'text/plain');

            $output = 'CRC32: ' . hash_file('crc32b', __FILE__) . "\n";

            $this->subject->start($request);
            $output .= 'MD5:   ' . md5_file(__FILE__) . "\n";
            $this->subject->stop($request, $response);

            $output .= 'SHA1:  ' . sha1_file(__FILE__) . "\n";
    
            $response->end($output);
        }));

        $result = `blackfire curl http://127.0.0.1:8080/ 2>&1`;
        $this->assertStringContainsString('Blackfire cURL completed', $result);
    }

    public function testInstrumentWithoutQueryKeepsResponse()
    {
        $this->spawn(function () {
            $server = $this->server(function ($request, $response) {
                $response->header('Content-Type', 'text/plain');
                $response->end('CRC32: ' . hash_file('crc32b', __FILE__) . "\n");
            });
            $this->subject->instrument($server);
            return $server;
        });

        $result = $this->curl('http://127.0.0.1:8080/');
        $this->assertStringStartsWith("HTTP/1.1 200 OK\r\n", $result);
        $this->assertStringContainsString("Content-Type: text/plain\r\n", $result);
        $this->assertStringNotContainsStringIgnoringCase('x-blackfire-response', $result);
        $this->assertStringEndsWith("\r\n\r\nCRC32: " . hash_file('crc32b', __FILE__) . "\n", $result);
    }

    public function testStartWithInvalidQueryThrows()
    {
        if (!extension_loaded('blackfire')) {
            $this->markTestSkipped('Blackfire extension is required.');
        }
        $this->spawn(fn () => $this->server(function ($request, $response) {
            try {
                $this->subject->start($request);
                $response->end('started');
            } catch (\UnexpectedValueException $e) {
                $response->end($e->getMessage());
            }
        }));

        $result = $this->curl('http://127.0.0.1:8080/', [CURLOPT_HTTPHEADER => ['X-Blackfire-Query: invalid']]);
        $this->assertStringStartsWith("HTTP/1.1 200 OK\r\n", $result);
        $this->assertStringEndsWith("\r\n\r\nCannot enable Blackfire profiler", $result);
    }
}
