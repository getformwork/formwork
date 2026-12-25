<?php

namespace Formwork\Tests\Unit;

use Formwork\App;
use Formwork\CoreServiceProvider;
use Formwork\Http\Request;
use Formwork\Services\Container;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesApplication;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionProperty;

#[CoversClass(CoreServiceProvider::class)]
#[UsesApplication]
final class CoreServiceProviderTest extends TestCase
{
    public function testTimezoneAndSessionAreConfigured(): void
    {
        $app = App::instance();
        $session = $app->request()->session();
        $timezone = date_default_timezone_get();

        date_default_timezone_set('Pacific/Auckland');
        $session->setDuration(1);

        try {
            new CoreServiceProvider()->boot($app);

            $this->assertSame($app->config()->getString('system.date.timezone'), date_default_timezone_get());
            $this->assertSame($app->config()->getInt('system.session.duration'), new ReflectionProperty($session, 'duration')->getValue($session));
        } finally {
            date_default_timezone_set($timezone);
        }
    }

    public function testRequestAlreadyDefinedIsKept(): void
    {
        $request = new Request(server: ['REQUEST_METHOD' => 'GET']);
        $container = new Container();
        $container->define(Request::class, $request);

        new CoreServiceProvider()->register($container);

        $this->assertSame($request, $container->get(Request::class));
    }
}
