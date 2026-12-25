<?php

namespace Formwork\Tests\Unit\Services;

use Formwork\Services\Container;
use Formwork\Services\ServiceDefinition;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Services\Fixtures\SimpleServiceFixture;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ServiceDefinition::class)]
final class ServiceDefinitionTest extends TestCase
{
    public function testNameIsTheOneOfTheDefinedService(): void
    {
        $this->assertSame('service', new Container()->define('service')->getName());
    }

    public function testParametersCanBeAddedAndRead(): void
    {
        $serviceDefinition = new Container()->define('service')
            ->parameter('options.enabled', true)
            ->parameter('options.name', 'example');

        $this->assertSame([
            'options' => [
                'enabled' => true,
                'name'    => 'example',
            ],
        ], $serviceDefinition->getParameters());
    }

    public function testParameterReplacementUsesTheLatestValue(): void
    {
        $serviceDefinition = new Container()->define('service')
            ->parameter('option', 'first')
            ->parameter('option', 'second');

        $this->assertSame(['option' => 'second'], $serviceDefinition->getParameters());
    }

    public function testCallbacksAndAliasesAreFluent(): void
    {
        $container = new Container();
        $callback = static function (): void {};

        $serviceDefinition = $container->define('service')
            ->onResolved($callback)
            ->alias('service.alias');

        $this->assertSame([$callback], $serviceDefinition->getResolvedCallbacks());
        $this->assertTrue($container->has('service.alias'));
    }

    public function testNewDefinitionsStartWithoutAnObjectOrCallbacks(): void
    {
        $serviceDefinition = new Container()->define('service');

        $this->assertNull($serviceDefinition->getObject());
        $this->assertSame([], $serviceDefinition->getResolvedCallbacks());
        $this->assertSame([], $serviceDefinition->getParameters());
    }

    public function testDirectObjectDefinitionsExposeTheirObject(): void
    {
        $simpleService = new SimpleServiceFixture();
        $serviceDefinition = new Container()->define('service', $simpleService);

        $this->assertSame($simpleService, $serviceDefinition->getObject());
    }

    public function testAliasesResolveToTheSameInstanceAsTheDefinition(): void
    {
        $container = new Container();
        $container->define(SimpleServiceFixture::class)->alias('simple');

        $this->assertSame($container->get(SimpleServiceFixture::class), $container->get('simple'));
    }
}
