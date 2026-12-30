<?php

namespace Formwork\Tests\Unit\Collections;

use Formwork\Collections\LazyItems;
use Formwork\Content\Model;
use Formwork\Fields\FieldCollection;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Fields\Fixtures\FieldFixture;
use LogicException;
use PHPUnit\Framework\Attributes\CoversTrait;
use ReflectionClass;

#[CoversTrait(LazyItems::class)]
final class LazyItemsTest extends TestCase
{
    public function testOnlyTheItemsAreLoadedWhenTheyAreUsed(): void
    {
        $reflectionClass = new ReflectionClass(FieldCollection::class);

        $collection = FieldCollection::createLazy(static fn(FieldCollection $fieldCollection): array => [
            'title' => new FieldFixture('title', ['type' => 'text'], $fieldCollection),
        ]);

        $model = $this->createStub(Model::class);
        $collection->setModel($model);
        $this->assertSame($model, $collection->model());
        $this->assertNull($collection->layout());
        $this->assertTrue($collection->isAssociative());
        $this->assertTrue($reflectionClass->isUninitializedLazyObject($collection));

        $this->assertSame(['title'], $collection->keys());
        $this->assertSame($collection, $collection->get('title')?->parentCollection());
        $this->assertSame($model, $collection->model());
        $this->assertCount(1, clone $collection);
    }

    public function testTheLoadedItemsAreCheckedByTheConstructor(): void
    {
        // @phpstan-ignore argument.type
        $collection = FieldCollection::createLazy(static fn(): array => ['title' => 'Hello']);

        $this->expectException(LogicException::class);
        $collection->count();
    }
}
