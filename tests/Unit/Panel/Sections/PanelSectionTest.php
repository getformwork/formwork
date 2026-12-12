<?php

namespace Formwork\Tests\Unit\Panel\Sections;

use Closure;
use Formwork\Panel\Sections\PanelSection;
use Formwork\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(PanelSection::class)]
final class PanelSectionTest extends TestCase
{
    public function testOptionalPropertiesHaveDefaults(): void
    {
        $section = new PanelSection('foo', ['view' => '@panel.foo']);

        $this->assertSame('foo', $section->id());
        $this->assertSame('@panel.foo', $section->view());
        $this->assertSame([], $section->vars());
        $this->assertNull($section->title());
        $this->assertSame('1-1', $section->width());
        $this->assertFalse($section->collapsible());
        $this->assertFalse($section->collapsed());
        $this->assertTrue($section->wrap());
        $this->assertNull($section->permissions());
        $this->assertTrue($section->visible());
        $this->assertNull($section->class());
        $this->assertSame([], $section->attributes());
    }

    public function testPropertiesAreExposed(): void
    {
        $section = new PanelSection('foo', [
            'view'        => '@panel.foo',
            'vars'        => ['key' => 'value'],
            'title'       => 'Foo',
            'width'       => '1-3',
            'collapsible' => true,
            'collapsed'   => true,
            'wrap'        => false,
            'permissions' => 'panel.foo',
            'visible'     => false,
            'class'       => 'bar',
            'attributes'  => ['id' => 'baz'],
        ]);

        $this->assertSame(['key' => 'value'], $section->vars());
        $this->assertSame('Foo', $section->title());
        $this->assertSame('1-3', $section->width());
        $this->assertTrue($section->collapsible());
        $this->assertTrue($section->collapsed());
        $this->assertFalse($section->wrap());
        $this->assertSame('panel.foo', $section->permissions());
        $this->assertFalse($section->visible());
        $this->assertSame('bar', $section->class());
        $this->assertSame(['id' => 'baz'], $section->attributes());
    }

    /**
     * @param array<mixed>|string $classes
     */
    #[DataProvider('classesProvider')]
    public function testClassesCanBeGivenAsAList(array|string $classes, string $expected): void
    {
        $this->assertSame($expected, (new PanelSection('foo', ['class' => $classes]))->class());
    }

    /**
     * @return iterable<string, array{array<mixed>|string, string}>
     */
    public static function classesProvider(): iterable
    {
        yield 'string' => ['foo bar', 'foo bar'];
        yield 'list' => [['foo', 'bar'], 'foo bar'];
        yield 'conditional classes' => [['foo', 'bar' => true, 'baz' => false], 'foo bar'];
    }

    public function testClosuresAreReplacedWhenResolved(): void
    {
        $section = new PanelSection('foo', [
            'view'    => '@panel.foo',
            'title'   => fn() => 'Foo',
            'visible' => fn() => false,
        ]);

        $resolved = $section->resolve(fn(Closure $closure) => $closure());

        $this->assertSame('Foo', $resolved->title());
        $this->assertFalse($resolved->visible());
        $this->assertSame('@panel.foo', $resolved->view());
        $this->assertNotSame($section, $resolved);
    }

    public function testClosuresOfTheExceptedPropertiesAreLeftToResolveLater(): void
    {
        $vars = fn() => ['key' => 'value'];

        $resolved = (new PanelSection('foo', ['view' => '@panel.foo', 'title' => fn() => 'Foo', 'vars' => $vars]))->resolve(fn(Closure $closure) => $closure(), except: ['vars']);

        $this->assertSame('Foo', $resolved->title());
        $this->assertSame($vars, $resolved->toArray()['vars']);
        $this->assertSame(['key' => 'value'], $resolved->resolve(fn(Closure $closure) => $closure())->vars());
    }

    public function testSerializationRoundTripIsStable(): void
    {
        $section = new PanelSection('foo', ['view' => '@panel.foo', 'width' => '1-2']);

        $this->assertSame(['view' => '@panel.foo', 'width' => '1-2', 'id' => 'foo'], $section->toArray());
        $this->assertSame($section->toArray(), PanelSection::fromArray($section->toArray())->toArray());
    }
}
