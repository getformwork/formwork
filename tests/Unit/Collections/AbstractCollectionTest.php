<?php

namespace Formwork\Tests\Unit\Collections;

use Formwork\Collections\AbstractCollection;
use Formwork\Collections\Attributes\Collection;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Collections\Fixtures\ImmutableMixedCollection;
use Formwork\Tests\Unit\Collections\Fixtures\InheritedNumberCollection;
use Formwork\Tests\Unit\Collections\Fixtures\NamedNumberCollection;
use Formwork\Tests\Unit\Collections\Fixtures\NumberCollection;
use Formwork\Tests\Unit\Collections\Fixtures\UndeclaredCollection;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(AbstractCollection::class)]
#[CoversClass(Collection::class)]
final class AbstractCollectionTest extends TestCase
{
    public function testDefinitionIsGivenByTheAttribute(): void
    {
        $numberCollection = new NumberCollection([1, 2]);

        $this->assertSame('int', $numberCollection->dataType());
        $this->assertTrue($numberCollection->isTyped());
        $this->assertTrue($numberCollection->isMutable());
        $this->assertFalse($numberCollection->isAssociative());
    }

    public function testValuesMustMatchTheTypeOfTheAttribute(): void
    {
        $numberCollection = new NumberCollection([1, 2]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('Value must be of type int to be added, string given');
        // @phpstan-ignore argument.type
        $numberCollection->add('three');
    }

    public function testAttributeIsInheritedFromTheParentClass(): void
    {
        $inheritedNumberCollection = new InheritedNumberCollection([1, 2]);

        $this->assertSame('int', $inheritedNumberCollection->dataType());
        $this->assertTrue($inheritedNumberCollection->isMutable());
    }

    public function testOptionsNotGivenAreInheritedFromTheParentClass(): void
    {
        $namedNumberCollection = new NamedNumberCollection(['one' => 1]);

        $this->assertTrue($namedNumberCollection->isAssociative());
        $this->assertSame('int', $namedNumberCollection->dataType());
        $this->assertTrue($namedNumberCollection->isMutable());
    }

    public function testInheritedOptionsCanBeChanged(): void
    {
        // @phpstan-ignore argument.type
        $immutableMixedCollection = new ImmutableMixedCollection(['one' => 1, 'two' => 'two']);

        $this->assertTrue($immutableMixedCollection->isAssociative());
        $this->assertNull($immutableMixedCollection->dataType());
        $this->assertFalse($immutableMixedCollection->isTyped());
        $this->assertFalse($immutableMixedCollection->isMutable());
    }

    public function testLoopsOverACollectionCanBeNested(): void
    {
        $numberCollection = new NumberCollection([3, 1, 2]);

        $visited = [];
        foreach ($numberCollection as $number) {
            foreach ($numberCollection as $otherNumber) {
                $visited[$number][] = $otherNumber;
            }
        }

        $this->assertSame([3 => [3, 1, 2], 1 => [3, 1, 2], 2 => [3, 1, 2]], $visited);
    }

    public function testCollectionsWithoutAttributeAreUntypedListsAndImmutable(): void
    {
        $undeclaredCollection = new UndeclaredCollection([1, 'two']);

        $this->assertNull($undeclaredCollection->dataType());
        $this->assertFalse($undeclaredCollection->isTyped());
        $this->assertFalse($undeclaredCollection->isAssociative());
        $this->assertFalse($undeclaredCollection->isMutable());
    }

    public function testKeyByChangesOnlyTheCopy(): void
    {
        $undeclaredCollection = new UndeclaredCollection([['id' => 'a'], ['id' => 'b']]);
        $keyedCollection = $undeclaredCollection->keyBy('id');

        $this->assertTrue($keyedCollection->isAssociative());
        $this->assertSame(['a', 'b'], $keyedCollection->keys());
        $this->assertFalse($undeclaredCollection->isAssociative());
        $this->assertFalse(new UndeclaredCollection()->isAssociative());
    }
}
