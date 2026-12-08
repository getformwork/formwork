<?php

namespace Formwork\Tests\Unit\Panel\Actions;

use Closure;
use Formwork\Panel\Actions\ActionItem;
use Formwork\Panel\Actions\ActionItemCollection;
use Formwork\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(ActionItemCollection::class)]
#[CoversClass(ActionItem::class)]
final class ActionItemCollectionTest extends TestCase
{
    public function testCollectionIsCreatedFromAnAssociativeArrayKeepingTheOrder(): void
    {
        $collection = ActionItemCollection::fromArray(['first' => ['label' => 'First'], 'second' => ['label' => 'Second']]);

        $this->assertSame(['first', 'second'], $collection->keys());
        $this->assertSame('second', $collection->get('second')?->id());
    }

    public function testCollectionSerializationRoundTripIsStable(): void
    {
        $data = ['first' => ['label' => 'First', 'id' => 'first']];

        $this->assertSame($data, ActionItemCollection::fromArray($data)->toArray());
    }

    public function testActionsAreResolved(): void
    {
        $collection = ActionItemCollection::fromArray(['first' => ['label' => fn() => 'First']]);

        $this->assertSame('First', $collection->resolve(fn(Closure $closure) => $closure())->get('first')?->label());
    }

    /**
     * @param array<string, array<string, mixed>> $actions
     * @param list<string>                        $expected
     */
    #[DataProvider('availableActionsProvider')]
    public function testOnlyAvailableActionsAreKept(array $actions, array $expected): void
    {
        $available = ActionItemCollection::fromArray($actions)->available(fn(string $permission) => $permission === 'panel.foo');

        $this->assertSame($expected, $available->keys());
    }

    /**
     * @return iterable<string, array{array<string, array<string, mixed>>, list<string>}>
     */
    public static function availableActionsProvider(): iterable
    {
        yield 'hidden actions' => [['first' => ['visible' => false], 'second' => []], ['second']];
        yield 'permissions' => [['first' => ['permissions' => 'panel.bar'], 'second' => ['permissions' => 'panel.foo']], ['second']];
        yield 'separators between actions' => [['first' => [], 'separator' => ['type' => 'separator'], 'second' => []], ['first', 'separator', 'second']];
        yield 'leading and trailing separators' => [['first' => ['type' => 'separator'], 'second' => [], 'third' => ['type' => 'separator']], ['second']];
        yield 'consecutive separators' => [['first' => [], 'second' => ['type' => 'separator'], 'third' => ['type' => 'separator'], 'fourth' => []], ['first', 'third', 'fourth']];
        yield 'separators next to unavailable actions' => [['first' => [], 'separator' => ['type' => 'separator'], 'second' => ['visible' => false]], ['first']];
        yield 'dropdowns without actions' => [['first' => ['type' => 'dropdown', 'children' => ['second' => ['visible' => false]]], 'third' => []], ['third']];
        yield 'groups without other actions' => [['first' => ['type' => 'group', 'children' => ['second' => ['visible' => false]]]], ['first']];
    }

    public function testAvailableActionsAreFilteredInsideDropdowns(): void
    {
        $available = ActionItemCollection::fromArray([
            'first' => ['type' => 'dropdown', 'children' => [
                'second'    => [],
                'separator' => ['type' => 'separator'],
                'third'     => ['permissions' => 'panel.bar'],
            ]],
        ])->available(fn(string $permission) => false);

        $this->assertSame(['second'], $available->get('first')?->children()?->keys());
    }
}
