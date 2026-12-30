<?php

declare(strict_types=1);

/**
 * HTTP server used by integration tests. Usage: php server.php <port>
 */

use SwooleBlackfire\Profiler;

require __DIR__ . '/../../vendor/autoload.php';

$port = (int)($argv[1] ?? 0);

$server = new \Swoole\Http\Server('127.0.0.1', $port);
$server->set([
    'worker_num' => 1,
    'log_level' => 4,
]);

$profiler = new Profiler();

$server->on('request', function (\Swoole\Http\Request $request, \Swoole\Http\Response $response) use ($profiler) {
    // Diagnostics: tests compare the worker PID to detect crashes of the worker
    if ($request->server['request_uri'] === '/pid') {
        $response->end((string)getmypid());
        return;
    }

    $session = null;
    try {
        $session = $profiler->start($request->header[Profiler::QUERY_HEADER] ?? null);

        // Some work to be profiled
        $body = hash('sha256', str_repeat('blackfire', 10000));

        $header = $session?->stop();
        if ($header !== null) {
            $response->header($header->name, $header->value);
        }
        $response->header('Content-Type', 'text/plain');
        $response->end($body);
    } catch (\Throwable $e) {
        $response->status(500);
        $response->end($e->getMessage());
    } finally {
        $session?->abort();
    }
});

$server->start();
