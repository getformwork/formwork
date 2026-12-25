<?php

namespace Formwork\Tests\Unit\Router\Events;

use Formwork\Router\Events\RoutesAfterLoadEvent;
use Formwork\Router\Events\RoutesBeforeLoadEvent;
use Formwork\Router\Events\RoutesLoadEvent;
use Formwork\Router\Router;
use Formwork\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(RoutesBeforeLoadEvent::class)]
#[CoversClass(RoutesLoadEvent::class)]
#[CoversClass(RoutesAfterLoadEvent::class)]
final class RoutesEventsTest extends TestCase
{
    /**
     * @param class-string<RoutesAfterLoadEvent|RoutesBeforeLoadEvent|RoutesLoadEvent> $class
     */
    #[DataProvider('eventProvider')]
    public function testEventsExposeTheRouter(string $class, string $name): void
    {
        $router = $this->createStub(Router::class);

        $event = new $class($router);

        $this->assertSame($name, $event->name());
        $this->assertSame($router, $event->router());
        $this->assertSame(['router' => $router], $event->data());
    }

    /**
     * @return iterable<string, array{class-string, string}>
     */
    public static function eventProvider(): iterable
    {
        yield 'before load' => [RoutesBeforeLoadEvent::class, 'routesBeforeLoad'];
        yield 'load' => [RoutesLoadEvent::class, 'routesLoad'];
        yield 'after load' => [RoutesAfterLoadEvent::class, 'routesAfterLoad'];
    }
}
