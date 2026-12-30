Blackfire Profiler for Swoole / Open Swoole [![Build Status](https://github.com/silpo-tech/swoole-blackfire/workflows/Tests/badge.svg?branch=master)](https://github.com/silpo-tech/swoole-blackfire/actions?query=workflow%3ATests+branch%3Amaster)
=============================

Profiling of requests handled by long-running HTTP servers, such as [Swoole](https://github.com/swoole/swoole-src)
and [Open Swoole](https://github.com/openswoole/ext-openswoole), via [Blackfire](https://blackfire.io/).

The library does not hook into the server and does not depend on the Swoole / Open Swoole API.
The application calls `start()` before handling a request and stops the returned session before sending the response headers.
This keeps the library compatible with any Swoole / Open Swoole version.

> Originally a fork of [upscalesoftware/swoole-blackfire](https://github.com/upscalesoftware/swoole-blackfire).
> Version 5 is a rewrite with a different API, see [Migration](#migration-from-upscaleswoole-blackfire).

## Requirements

- PHP 8.1+
- [Blackfire PHP extension](https://blackfire.io/docs/up-and-running/installation) and agent to profile requests.
  Without the extension the profiler does nothing.

## Installation

```bash
composer require silpo-tech/swoole-blackfire
```

## Usage

Create one profiler per worker process and surround request handling with the profiler calls:

```php
use SwooleBlackfire\Profiler;

$profiler = new Profiler();

$server->on('request', function ($request, $response) use ($profiler) {
    $session = null;
    try {
        // Null unless the request carries X-Blackfire-Query and the profiler is free
        $session = $profiler->start($request->header[Profiler::QUERY_HEADER] ?? null);

        $body = handle($request); // application code to be profiled

        // Stop before sending response headers: results are sent back in a response header
        $header = $session?->stop();
        if ($header !== null) {
            $response->header($header->name, $header->value);
        }
        $response->end($body);
    } finally {
        // Abort profiling if the request failed before stop()
        $session?->abort();
    }
});
```

With PSR-7 responses add the header before emitting the response:

```php
$header = $session?->stop();
if ($header !== null) {
    $psrResponse = $psrResponse->withHeader($header->name, $header->value);
}
```

Profile requests with [blackfire curl](https://blackfire.io/docs/profiling-cookbooks/profiling-http-via-cli)
or the [browser extension](https://blackfire.io/docs/integrations/browsers/chrome):

```bash
blackfire curl http://127.0.0.1:8080/
```

### API

- `Profiler::start(?string $query): ?ProfilingSession` starts profiling when the `X-Blackfire-Query` header value
  is given. Returns `null` without the query, without the extension or while another request is being profiled.
  Throws `\RuntimeException` when the probe cannot be enabled, e.g. for an invalid query.
- `ProfilingSession::stop(): ?ResponseHeader` stops profiling and returns the `x-blackfire-response` header.
- `ProfilingSession::abort(): void` aborts profiling without producing a header. Safe to call at any time.
  A session that goes out of scope unfinished is aborted as well.
- `Profiler::isProfiling(): bool`, `Profiler::isAvailable(): bool`, `ProfilingSession::isActive(): bool`.

Only the request that started profiling holds the session, so concurrent requests cannot stop or abort it.

## Limitations

- One profiler instance profiles one request at a time; concurrent requests are not profiled.
- The Blackfire probe profiles the whole process. In coroutine mode the work of concurrent requests of the same
  worker is included in the profile.
- Code executed after `stop()`, such as sending the response body, is not profiled.
- Profiling is not stopped automatically when the response starts being sent: stop the session before the first
  `write()` / `end()` / `sendfile()`, otherwise the results cannot be returned in a header.

## Migration from upscale/swoole-blackfire

| upscale/swoole-blackfire 4.x                     | silpo-tech/swoole-blackfire 5.x                          |
|--------------------------------------------------|----------------------------------------------------------|
| `$profiler->instrument($server)`                 | `start()`, `$session->stop()`, `$session->abort()` in the request handler |
| `$profiler->inspect($request, $response, $fn)`   | `start()` before and `stop()` after `$fn`                |
| `$profiler->start($request)`                     | `$session = $profiler->start($request->header[Profiler::QUERY_HEADER] ?? null)` |
| `$profiler->stop($request, $response)`           | `$header = $session?->stop()` and add `$header` to the response |
| Namespace `Upscale\Swoole\Blackfire`             | Namespace `SwooleBlackfire`                              |

Dependencies on `upscale/swoole-reflection`, `upscale/ext-swoole` and `upscale/ext-openswoole` are removed.

## Testing

```bash
vendor/bin/phpunit --testsuite unit
vendor/bin/phpunit --testsuite integration
```

Integration tests start a real server and require the `swoole` or `openswoole` extension.
The profiling test additionally requires the `blackfire` extension and CLI with `BLACKFIRE_CLIENT_ID` /
`BLACKFIRE_CLIENT_TOKEN` and a running agent; otherwise it is skipped, or fails with `BLACKFIRE_TESTS_REQUIRED=1`
(set in CI).

## License

Licensed under the [Apache License, Version 2.0](LICENSE.txt).
