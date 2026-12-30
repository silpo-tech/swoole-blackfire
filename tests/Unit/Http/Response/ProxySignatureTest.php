<?php
declare(strict_types=1);

namespace SilpoTech\Swoole\Blackfire\Tests\Unit\Http\Response;

use PHPUnit\Framework\TestCase;
use SilpoTech\Swoole\Blackfire\Http\Response\Observable;
use SilpoTech\Swoole\Blackfire\Http\Response\Proxy;

/**
 * Compatibility of the response wrappers with the loaded Swoole / Open Swoole extension
 */
class ProxySignatureTest extends TestCase
{
    /**
     * Loading the classes fails with a fatal error if a method signature is incompatible with the loaded extension
     */
    public function testClassesAreCompatibleWithExtension(): void
    {
        $this->assertTrue(is_subclass_of(Proxy::class, \Swoole\Http\Response::class));
        $this->assertTrue(is_subclass_of(Observable::class, Proxy::class));
    }

    /**
     * The proxy is not initialized natively: a method it does not override would run on an unusable response
     */
    public function testProxyDelegatesAllPublicMethods(): void
    {
        $response = new \ReflectionClass(\Swoole\Http\Response::class);
        $missing = [];
        foreach ($response->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->isStatic() || in_array($method->getName(), ['__construct', '__destruct'], true)) {
                continue;
            }
            $declaringClass = (new \ReflectionMethod(Proxy::class, $method->getName()))->getDeclaringClass();
            if ($declaringClass->getName() !== Proxy::class) {
                $missing[] = $method->getName();
            }
        }

        $this->assertSame(
            [],
            $missing,
            sprintf('%s does not delegate methods of %s', Proxy::class, $response->getName())
        );
    }
}
