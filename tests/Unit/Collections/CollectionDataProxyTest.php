<?php

namespace Formwork\Tests\Unit\Collections;

use Formwork\Collections\Collection;
use Formwork\Collections\CollectionDataProxy;
use Formwork\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(CollectionDataProxy::class)]
final class CollectionDataProxyTest extends TestCase
{
    public function testPropertiesAreReadFromEveryItem(): void
    {
        $collection = Collection::from([
            'item1' => (object) ['key' => 'value1'],
            'item2' => (object) ['key' => 'value2'],
        ]);

        $this->assertSame(
            [
                'item1' => 'value1',
                'item2' => 'value2',
            ],

            // @phpstan-ignore property.notFound
            $collection->everyItem()->key->toArray(),
        );
    }

    public function testPropertiesAreSetOnEveryItem(): void
    {
        $collection = Collection::from([
            'item1' => (object) ['key' => 'value1'],
            'item2' => (object) ['key' => 'value2'],
        ]);

        // @phpstan-ignore property.notFound
        $collection->everyItem()->key = 'newValue';

        $this->assertSame(
            [
                'item1' => 'newValue',
                'item2' => 'newValue',
            ],

            // @phpstan-ignore method.nonObject
            $collection->everyItem()->key->toArray(),
        );
    }

    public function testMethodsAreCalledOnEveryItem(): void
    {
        $collection = Collection::from([
            'item1' => new class {
                public function greet(): string
                {
                    return 'Hello from item1';
                }
            },
            'item2' => new class {
                public function greet(): string
                {
                    return 'Hello from item2';
                }
            },
        ], typed: false);

        $this->assertSame(
            [
                'item1' => 'Hello from item1',
                'item2' => 'Hello from item2',
            ],
            $collection->everyItem()->greet()->toArray(),
        );
    }
}
