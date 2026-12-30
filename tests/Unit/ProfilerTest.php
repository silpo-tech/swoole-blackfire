<?php

declare(strict_types=1);

namespace SwooleBlackfire\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SwooleBlackfire\Profiler;

final class ProfilerTest extends TestCase
{
    /** @var FakeProbe[] */
    private array $probes = [];

    private function profiler(bool $enableResult = true, ?string $responseLine = null): Profiler
    {
        return new Profiler(function (string $query) use ($enableResult, $responseLine): FakeProbe {
            $probe = $responseLine === null
                ? new FakeProbe($query, $enableResult)
                : new FakeProbe($query, $enableResult, $responseLine);
            $this->probes[] = $probe;
            return $probe;
        });
    }

    public static function missingQueryProvider(): array
    {
        return ['null' => [null], 'empty' => ['']];
    }

    #[DataProvider('missingQueryProvider')]
    public function testStartWithoutQueryDoesNotProfile(?string $query): void
    {
        $profiler = $this->profiler();

        $this->assertNull($profiler->start($query));
        $this->assertFalse($profiler->isProfiling());
        $this->assertSame([], $this->probes);
    }

    public function testStartEnablesProbeForQuery(): void
    {
        $profiler = $this->profiler();

        $session = $profiler->start('signature=abc');

        $this->assertNotNull($session);
        $this->assertTrue($session->isActive());
        $this->assertTrue($profiler->isProfiling());
        $this->assertCount(1, $this->probes);
        $this->assertSame('signature=abc', $this->probes[0]->query);
        $this->assertSame(1, $this->probes[0]->enableCalls);
    }

    public function testStartWhileProfilingIsIgnored(): void
    {
        $profiler = $this->profiler();
        $session = $profiler->start('first');

        $this->assertNull($profiler->start('second'));
        $this->assertCount(1, $this->probes);
        $this->assertTrue($session?->isActive());
    }

    public function testStartThrowsWhenProbeCannotBeEnabled(): void
    {
        $profiler = $this->profiler(enableResult: false);

        try {
            $profiler->start('signature=abc');
            $this->fail('Exception expected');
        } catch (\RuntimeException $e) {
            $this->assertSame('Cannot enable Blackfire profiler.', $e->getMessage());
        }
        $this->assertFalse($profiler->isProfiling());
    }

    public function testStopClosesProbeAndReturnsResponseHeader(): void
    {
        $profiler = $this->profiler();
        $session = $profiler->start('signature=abc');

        $header = $session?->stop();

        $this->assertNotNull($header);
        $this->assertSame('x-blackfire-response', $header->name);
        $this->assertSame('continue=false&signature=abc', $header->value);
        $this->assertSame(1, $this->probes[0]->closeCalls);
        $this->assertFalse($session->isActive());
        $this->assertFalse($profiler->isProfiling());
    }

    public function testStopKeepsColonsInHeaderValue(): void
    {
        $profiler = $this->profiler(responseLine: 'Blackfire-Response: url=http://example.com:8080/');

        $this->assertSame('url=http://example.com:8080/', $profiler->start('signature=abc')?->stop()?->value);
    }

    public function testStopWithMalformedResponseLineReturnsNull(): void
    {
        $profiler = $this->profiler(responseLine: 'garbage');
        $session = $profiler->start('signature=abc');

        $this->assertNull($session?->stop());
        $this->assertSame(1, $this->probes[0]->closeCalls);
        $this->assertFalse($profiler->isProfiling());
    }

    public function testStopTwiceReturnsNullAndClosesOnce(): void
    {
        $profiler = $this->profiler();
        $session = $profiler->start('signature=abc');
        $session?->stop();

        $this->assertNull($session?->stop());
        $this->assertSame(1, $this->probes[0]->closeCalls);
    }

    public function testAbortClosesProbeWithoutHeader(): void
    {
        $profiler = $this->profiler();
        $session = $profiler->start('signature=abc');

        $session?->abort();

        $this->assertSame(1, $this->probes[0]->closeCalls);
        $this->assertFalse($session?->isActive());
        $this->assertFalse($profiler->isProfiling());
        $this->assertNull($session?->stop());
    }

    public function testAbortAfterStopDoesNotCloseTwice(): void
    {
        $profiler = $this->profiler();
        $session = $profiler->start('signature=abc');
        $session?->stop();

        $session?->abort();

        $this->assertSame(1, $this->probes[0]->closeCalls);
    }

    public function testDestroyedSessionReleasesProfiler(): void
    {
        $profiler = $this->profiler();
        $session = $profiler->start('signature=abc');

        unset($session);

        $this->assertSame(1, $this->probes[0]->closeCalls);
        $this->assertFalse($profiler->isProfiling());
    }

    public function testProfilerCanBeReusedForNextRequest(): void
    {
        $profiler = $this->profiler();
        $profiler->start('first')?->stop();

        $this->assertNotNull($profiler->start('second'));
        $this->assertCount(2, $this->probes);
    }

    /**
     * Concurrent request (e.g. another coroutine of the same worker) must not affect the profiled one
     */
    public function testConcurrentRequestCannotFinishForeignProfiling(): void
    {
        $profiler = $this->profiler();
        $profiled = $profiler->start('signature=abc');

        // Concurrent request: profiling is not started for it, so it has nothing to stop or abort
        $concurrent = $profiler->start('signature=other');
        $this->assertNull($concurrent);
        $this->assertNull($concurrent?->stop());
        $concurrent?->abort();

        $this->assertSame(0, $this->probes[0]->closeCalls);
        $this->assertTrue($profiled?->isActive());
        $this->assertSame('x-blackfire-response', $profiled?->stop()?->name);
    }

    public function testDefaultProbeIsNotUsedWithoutExtension(): void
    {
        if (Profiler::isAvailable()) {
            $this->markTestSkipped('Blackfire extension is loaded.');
        }

        $profiler = new Profiler();

        $this->assertNull($profiler->start('signature=abc'));
        $this->assertFalse($profiler->isProfiling());
    }
}
