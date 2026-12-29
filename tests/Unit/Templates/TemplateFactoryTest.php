<?php

namespace Formwork\Tests\Unit\Templates;

use Formwork\App;
use Formwork\Config\Config;
use Formwork\Schemes\Scheme;
use Formwork\Schemes\SchemeFactory;
use Formwork\Schemes\Schemes;
use Formwork\Services\Container;
use Formwork\Templates\Template;
use Formwork\Templates\TemplateFactory;
use Formwork\Tests\TestCase;
use Formwork\Tests\UsesApplication;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(TemplateFactory::class)]
#[UsesApplication]
final class TemplateFactoryTest extends TestCase
{
    public function testTemplateIsBuiltWithSchemeAndTemplatesPath(): void
    {
        $scheme = $this->createStub(Scheme::class);
        $schemes = $this->createMock(Schemes::class);
        $schemes->method('has')->willReturn(true);
        $schemes->expects($this->once())->method('get')->with('pages.post')->willReturn($scheme);

        $template = $this->createStub(Template::class);
        $container = $this->createMock(Container::class);
        $container->expects($this->once())
            ->method('build')
            ->with(Template::class, $this->callback(function (array $parameters) use ($scheme): bool {
                $this->assertSame('post', $parameters['name']);
                $this->assertSame('/templates/path', $parameters['path']);
                $this->assertSame($scheme, $parameters['scheme']);
                return true;
            }))
            ->willReturn($template);

        $templateFactory = new TemplateFactory($container, $this->config('/templates/path'), $schemes, App::instance()->getService(SchemeFactory::class));

        $this->assertSame($template, $templateFactory->make('post'));
    }

    public function testTemplatesWithoutASchemeUseTheOneOfThePages(): void
    {
        $scheme = App::instance()->getService(TemplateFactory::class)->make('landing-page')->scheme();

        $this->assertSame('pages.landing-page', $scheme->id());
        $this->assertSame('Landing page', $scheme->title());
        $this->assertSame(App::instance()->schemes()->get('pages.page')->fieldNames(), $scheme->fieldNames());
    }

    private function config(string $templatesPath): Config
    {
        return new Config(['system' => ['templates' => ['path' => $templatesPath]]], resolved: true);
    }
}
