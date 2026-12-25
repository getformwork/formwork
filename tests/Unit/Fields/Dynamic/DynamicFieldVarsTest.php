<?php

namespace Formwork\Tests\Unit\Fields\Dynamic;

use ArrayObject;
use Formwork\Fields\Dynamic\DynamicFieldVars;
use Formwork\Services\Container;
use Formwork\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;

#[CoversClass(DynamicFieldVars::class)]
final class DynamicFieldVarsTest extends TestCase
{
    public function testLoadersAreCalledOnceAndOnlyWhenNeeded(): void
    {
        $calls = new ArrayObject();
        $dynamicFieldVars = new DynamicFieldVars(new Container(), [function () use ($calls): array {
            $calls[] = true;
            return ['answer' => 42];
        }]);

        $this->assertCount(0, $calls);

        $this->assertSame(['answer' => 42], $dynamicFieldVars->all());
        $this->assertSame(['answer' => 42], $dynamicFieldVars->all());
        $this->assertCount(1, $calls);
    }

    public function testLoadersGetTheServicesTheyRequire(): void
    {
        $container = new Container();
        $container->define(ArrayObject::class, $arrayObject = new ArrayObject());

        $dynamicFieldVars = new DynamicFieldVars($container);
        $dynamicFieldVars->add(fn(ArrayObject $service): array => ['service' => $service]);

        $this->assertSame(['service' => $arrayObject], $dynamicFieldVars->all());
    }

    public function testVariablesCanBeAddedAfterTheOthersAreLoaded(): void
    {
        $dynamicFieldVars = new DynamicFieldVars(new Container(), [fn(): array => ['a' => 1, 'b' => 1]]);
        $dynamicFieldVars->all();

        $dynamicFieldVars->add(fn(): array => ['b' => 2, 'c' => 2]);

        $this->assertSame(['a' => 1, 'b' => 2, 'c' => 2], $dynamicFieldVars->all());
    }

    public function testFailingLoadersAreCalledAgain(): void
    {
        $calls = new ArrayObject();
        $dynamicFieldVars = new DynamicFieldVars(new Container(), [function () use ($calls): array {
            $calls[] = true;
            return count($calls) > 1 ? ['answer' => 42] : throw new RuntimeException('Not ready');
        }]);

        $this->captureException(RuntimeException::class, $dynamicFieldVars->all(...));

        $this->assertSame(['answer' => 42], $dynamicFieldVars->all());
    }
}
