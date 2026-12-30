<?php

declare(strict_types=1);

namespace SwooleBlackfire\Tests\Integration;

use PHPUnit\Framework\TestCase;

/**
 * Runs tests/Integration/server.php in a separate process and sends real requests to it.
 *
 * Requires the swoole or openswoole extension. Profiling test additionally requires the blackfire extension,
 * the blackfire CLI and Blackfire credentials.
 */
final class ServerTest extends TestCase
{
    private const PORT = 18080;

    /** @var resource|null */
    private static $process = null;

    /**
     * Server stdout / stderr: Swoole logs, PHP errors and crashes of workers
     */
    private static ?string $logFile = null;

    public static function setUpBeforeClass(): void
    {
        if (!class_exists(\Swoole\Http\Server::class)) {
            return;
        }

        self::$logFile = (string)tempnam(sys_get_temp_dir(), 'swoole-blackfire-server-');
        $command = [PHP_BINARY, __DIR__ . '/server.php', (string)self::PORT];
        $output = ['file', self::$logFile, 'a'];
        self::$process = proc_open($command, [1 => $output, 2 => $output], $pipes);

        $deadline = microtime(true) + 10;
        while (microtime(true) < $deadline) {
            $socket = @fsockopen('127.0.0.1', self::PORT, $errno, $error, 0.1);
            if ($socket !== false) {
                fclose($socket);
                return;
            }
            usleep(100000);
        }
        $log = self::serverLog();
        self::tearDownAfterClass();
        throw new \RuntimeException("Test server has not started. Server output:\n" . $log);
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$process !== null) {
            // SIGTERM to the server master process, it shuts down its workers
            proc_terminate(self::$process, 15);
            proc_close(self::$process);
            self::$process = null;
        }
        if (self::$logFile !== null) {
            @unlink(self::$logFile);
            self::$logFile = null;
        }
    }

    protected function setUp(): void
    {
        if (self::$process === null) {
            $this->markTestSkipped('Swoole or Open Swoole extension is required.');
        }
    }

    public function testRequestWithoutQueryIsNotProfiled(): void
    {
        [$status, $headers, $body] = $this->request('/');

        $this->assertSame(200, $status);
        $this->assertArrayNotHasKey('x-blackfire-response', $headers);
        $this->assertSame(64, strlen($body));
    }

    public function testRequestWithInvalidQueryDoesNotBreakServer(): void
    {
        if (!extension_loaded('blackfire')) {
            $this->markTestSkipped('Blackfire extension is required.');
        }

        $this->request('/', ['X-Blackfire-Query: invalid']);
        [$status] = $this->request('/');

        $this->assertSame(200, $status);
    }

    public function testBlackfireCurlProfilesRequest(): void
    {
        if (!extension_loaded('blackfire')) {
            $this->skipOrFail('Blackfire extension is required.');
        }
        if (trim((string)shell_exec('command -v blackfire')) === '') {
            $this->skipOrFail('Blackfire CLI is required.');
        }
        if (!getenv('BLACKFIRE_CLIENT_ID') || !getenv('BLACKFIRE_CLIENT_TOKEN')) {
            $this->skipOrFail('Blackfire client credentials are required.');
        }

        $output = (string)shell_exec(sprintf('blackfire curl http://127.0.0.1:%d/ 2>&1', self::PORT));

        $this->assertStringContainsString(
            'Blackfire cURL completed',
            $output,
            "Server output:\n" . self::serverLog(),
        );
    }

    private static function serverLog(): string
    {
        $log = self::$logFile !== null ? (string)@file_get_contents(self::$logFile) : '';
        return $log !== '' ? $log : '(empty)';
    }

    /**
     * Skip a test missing its environment, or fail it when the environment is mandatory (BLACKFIRE_TESTS_REQUIRED=1)
     */
    private function skipOrFail(string $reason): never
    {
        if (getenv('BLACKFIRE_TESTS_REQUIRED') === '1') {
            $this->fail($reason . ' Set up the environment or unset BLACKFIRE_TESTS_REQUIRED.');
        }
        $this->markTestSkipped($reason);
    }

    /**
     * @param string[] $headers
     * @return array{0: int, 1: array<string, string>, 2: string}
     */
    private function request(string $path, array $headers = []): array
    {
        $context = stream_context_create(['http' => [
            'header' => $headers,
            'ignore_errors' => true,
            'timeout' => 5,
        ]]);
        $body = (string)file_get_contents(sprintf('http://127.0.0.1:%d%s', self::PORT, $path), false, $context);
        $responseHeaders = function_exists('http_get_last_response_headers')
            ? (http_get_last_response_headers() ?? [])
            : ($http_response_header ?? []);

        preg_match('#^HTTP/\S+ (\d{3})#', $responseHeaders[0] ?? '', $matches);
        $parsed = [];
        foreach (array_slice($responseHeaders, 1) as $line) {
            [$name, $value] = array_pad(explode(':', $line, 2), 2, '');
            $parsed[strtolower(trim($name))] = trim($value);
        }

        return [(int)($matches[1] ?? 0), $parsed, $body];
    }
}
