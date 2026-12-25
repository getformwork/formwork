<?php

namespace Formwork\Tests\Unit\Schemes;

use Formwork\Schemes\Scheme;
use Formwork\Schemes\SchemeFactory;
use Formwork\Services\Container;
use Formwork\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(SchemeFactory::class)]
final class SchemeFactoryTest extends TestCase
{
    public function testSchemeIsBuiltThroughTheContainerWithIdAndData(): void
    {
        $scheme = $this->createStub(Scheme::class);
        $container = $this->createMock(Container::class);
        $container->expects($this->once())
            ->method('build')
            ->with(Scheme::class, ['id' => 'pages.post', 'data' => ['title' => 'Post']])
            ->willReturn($scheme);

        $this->assertSame($scheme, (new SchemeFactory($container))->make('pages.post', ['title' => 'Post']));
    }

    public function testDataDefaultsToAnEmptyArray(): void
    {
        $container = $this->createMock(Container::class);
        $container->expects($this->once())
            ->method('build')
            ->with(Scheme::class, ['id' => 'files.file', 'data' => []])
            ->willReturn($this->createStub(Scheme::class));

        (new SchemeFactory($container))->make('files.file');
    }
}
