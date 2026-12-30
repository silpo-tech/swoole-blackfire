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

    /**
     * Blackfire probe log of the server
     */
    private static ?string $probeLogFile = null;

    public static function setUpBeforeClass(): void
    {
        if (!class_exists(\Swoole\Http\Server::class)) {
            return;
        }

        self::$logFile = (string)tempnam(sys_get_temp_dir(), 'swoole-blackfire-server-');
        $command = [PHP_BINARY];
        if (extension_loaded('blackfire')) {
            self::$probeLogFile = (string)tempnam(sys_get_temp_dir(), 'swoole-blackfire-probe-');
            array_push($command, '-d', 'blackfire.log_level=4', '-d', 'blackfire.log_file=' . self::$probeLogFile);
        }
        array_push($command, __DIR__ . '/server.php', (string)self::PORT);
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
        foreach ([self::$logFile, self::$probeLogFile] as $file) {
            if ($file !== null) {
                @unlink($file);
            }
        }
        self::$logFile = null;
        self::$probeLogFile = null;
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

        $pidBefore = $this->request('/pid')[2];
        $output = (string)shell_exec(sprintf('blackfire curl http://127.0.0.1:%d/ 2>&1', self::PORT));
        // Let the server flush its logs and restart a crashed worker
        usleep(500000);
        $pidAfter = $this->request('/pid')[2];

        $this->assertStringContainsString(
            'Blackfire cURL completed',
            $output,
            sprintf(
                "Worker PID before: %s, after: %s%s\nServer output:\n%s\nProbe log (tail):\n%s",
                $pidBefore,
                $pidAfter,
                $pidBefore !== $pidAfter ? ' (worker restarted: it crashed)' : '',
                self::serverLog(),
                self::probeLog(),
            ),
        );
    }

    private static function serverLog(): string
    {
        return self::readLog(self::$logFile);
    }

    private static function probeLog(): string
    {
        // Skip noise logged by the probe at startup
        $lines = array_filter(
            explode("\n", self::readLog(self::$probeLogFile)),
            static fn (string $line): bool => !str_contains($line, 'ignored but its internal handler is NULL'),
        );
        return implode("\n", array_slice($lines, -60));
    }

    private static function readLog(?string $file): string
    {
        $log = $file !== null ? trim((string)@file_get_contents($file)) : '';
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
