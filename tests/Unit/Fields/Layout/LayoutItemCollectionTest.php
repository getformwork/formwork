<?php

namespace Formwork\Tests\Unit\Fields\Layout;

use Formwork\Fields\Layout\LayoutItem;
use Formwork\Fields\Layout\LayoutItemCollection;
use Formwork\Tests\BuildsTranslations;
use Formwork\Tests\TestCase;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(LayoutItemCollection::class)]
final class LayoutItemCollectionTest extends TestCase
{
    use BuildsTranslations;

    public function testItemsAreKeyedAndNamedByTheirKey(): void
    {
        $collection = $this->layoutCollection(['main' => ['fields' => ['a']], 'side' => []]);

        $this->assertSame(['main', 'side'], $collection->keys());
        $this->assertInstanceOf(LayoutItem::class, $collection->get('main'));
        $this->assertSame('side', $collection->get('side')?->name());
    }

    public function testCollectionIsAssociativeAndTyped(): void
    {
        $collection = $this->layoutCollection([]);

        $this->assertTrue($collection->isAssociative());
        $this->assertSame(LayoutItem::class, $collection->dataType());
    }

    public function testExplicitNameInTheDefinitionWinsOverTheKey(): void
    {
        $collection = $this->layoutCollection(['main' => ['name' => 'other']]);

        $this->assertSame('other', $collection->get('main')?->name());
    }

    public function testListShapedDefinitionsAreRejected(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('Associative collections cannot be created from non-associative data');

        $this->layoutCollection($this->unchecked([['label' => 'Zero']]));
    }

    public function testOrderIsReadFromTheDefinition(): void
    {
        $collection = $this->layoutCollection(['a' => ['order' => 5], 'b' => []]);

        $this->assertSame(5, $collection->get('a')?->order());
        $this->assertSame(PHP_INT_MAX, $collection->get('b')?->order());
    }

    /**
     * @param array<string, array<string, mixed>> $data
     */
    private function layoutCollection(array $data): LayoutItemCollection
    {
        return new LayoutItemCollection($data, $this->translationsWith([]));
    }
}
