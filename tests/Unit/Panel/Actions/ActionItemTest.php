<?php

namespace Formwork\Tests\Unit\Panel\Actions;

use Closure;
use Formwork\Panel\Actions\ActionItem;
use Formwork\Panel\Actions\ActionItemCollection;
use Formwork\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(ActionItem::class)]
final class ActionItemTest extends TestCase
{
    public function testOptionalPropertiesHaveDefaults(): void
    {
        $action = new ActionItem('foo', []);

        $this->assertSame('foo', $action->id());
        $this->assertSame('button', $action->type());
        $this->assertNull($action->label());
        $this->assertNull($action->icon());
        $this->assertFalse($action->iconOnly());
        $this->assertSame('link', $action->variant());
        $this->assertNull($action->permissions());
        $this->assertTrue($action->visible());
        $this->assertFalse($action->disabled());
        $this->assertNull($action->modal());
        $this->assertNull($action->modalAction());
        $this->assertNull($action->command());
        $this->assertNull($action->uri());
        $this->assertNull($action->target());
        $this->assertFalse($action->submit());
        $this->assertNull($action->formAction());
        $this->assertNull($action->badge());
        $this->assertNull($action->class());
        $this->assertNull($action->labelClass());
        $this->assertSame([], $action->data());
        $this->assertNull($action->children());
    }

    public function testPropertiesAreExposed(): void
    {
        $action = new ActionItem('foo', [
            'label'       => 'Foo',
            'icon'        => 'bar',
            'iconOnly'    => true,
            'variant'     => 'accent',
            'permissions' => 'panel.foo',
            'visible'     => false,
            'disabled'    => true,
            'modal'       => 'fooModal',
            'modalAction' => '/foo/',
            'command'     => 'foo',
            'target'      => 'foo-target',
            'submit'      => true,
            'formAction'  => '?foo',
            'badge'       => 'en',
            'class'       => 'show-from-md',
            'labelClass'  => 'show-from-lg',
            'data'        => ['key' => 'value'],
        ]);

        $this->assertSame('Foo', $action->label());
        $this->assertSame('bar', $action->icon());
        $this->assertTrue($action->iconOnly());
        $this->assertSame('accent', $action->variant());
        $this->assertSame('panel.foo', $action->permissions());
        $this->assertFalse($action->visible());
        $this->assertTrue($action->disabled());
        $this->assertSame('fooModal', $action->modal());
        $this->assertSame('/foo/', $action->modalAction());
        $this->assertSame('foo', $action->command());
        $this->assertSame('foo-target', $action->target());
        $this->assertTrue($action->submit());
        $this->assertSame('?foo', $action->formAction());
        $this->assertSame('en', $action->badge());
        $this->assertSame('show-from-md', $action->class());
        $this->assertSame('show-from-lg', $action->labelClass());
        $this->assertSame(['key' => 'value'], $action->data());
    }

    /**
     * @param array<mixed>|string $classes
     */
    #[DataProvider('classesProvider')]
    public function testClassesCanBeGivenAsAList(array|string $classes, string $expected): void
    {
        $action = new ActionItem('foo', ['class' => $classes, 'labelClass' => $classes]);

        $this->assertSame($expected, $action->class());
        $this->assertSame($expected, $action->labelClass());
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

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('typeProvider')]
    public function testTypeDependsOnTheUriUnlessGiven(array $data, string $type): void
    {
        $this->assertSame($type, (new ActionItem('foo', $data))->type());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function typeProvider(): iterable
    {
        yield 'button' => [[], 'button'];
        yield 'link' => [['uri' => '/foo/'], 'link'];
        yield 'link without URI' => [['uri' => null], 'link'];
        yield 'given type' => [['type' => 'dropdown', 'uri' => '/foo/'], 'dropdown'];
    }

    public function testChildrenAreConvertedToACollection(): void
    {
        $action = new ActionItem('foo', ['type' => 'dropdown', 'children' => ['first' => ['label' => 'First']]]);

        $this->assertInstanceOf(ActionItemCollection::class, $children = $action->children());
        $this->assertSame('first', $children->get('first')?->id());
    }

    public function testClosuresAreReplacedWhenResolved(): void
    {
        $action = new ActionItem('foo', [
            'label'    => fn() => 'Foo',
            'disabled' => fn() => true,
            'icon'     => 'bar',
        ]);

        $resolved = $action->resolve(fn(Closure $closure) => $closure());

        $this->assertSame('Foo', $resolved->label());
        $this->assertTrue($resolved->disabled());
        $this->assertSame('bar', $resolved->icon());
        $this->assertNotSame($action, $resolved);
    }

    public function testChildrenAreResolvedAlsoWhenGivenByAClosure(): void
    {
        $action = new ActionItem('foo', [
            'type'     => 'dropdown',
            'children' => fn() => ['first' => ['label' => fn() => 'First']],
        ]);

        $children = $action->resolve(fn(Closure $closure) => $closure())->children();

        $this->assertInstanceOf(ActionItemCollection::class, $children);
        $this->assertSame('First', $children->get('first')?->label());
    }

    public function testSerializationRoundTripIsStable(): void
    {
        $action = new ActionItem('foo', ['label' => 'Foo', 'type' => 'dropdown', 'children' => ['first' => ['label' => 'First']]]);

        $this->assertSame([
            'label'    => 'Foo',
            'type'     => 'dropdown',
            'children' => ['first' => ['label' => 'First', 'id' => 'first']],
            'id'       => 'foo',
        ], $action->toArray());
        $this->assertSame($action->toArray(), ActionItem::fromArray($action->toArray())->toArray());
    }
}
