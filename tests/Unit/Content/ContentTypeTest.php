<?php

namespace Formwork\Tests\Unit\Content;

use Formwork\Cache\ArrayCache;
use Formwork\Content\ContentType;
use Formwork\Content\Query;
use Formwork\Tests\TestCase;
use Formwork\Tests\Unit\Content\Fixtures\CountingContentType;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\SimpleCache\CacheInterface;

#[CoversClass(ContentType::class)]
#[CoversClass(Query::class)]
final class ContentTypeTest extends TestCase
{
    public function testItemsAreReadOnceForDifferentQueries(): void
    {
        $contentType = $this->contentType();

        $this->assertSame(2, $contentType->count());
        $this->assertSame(['a'], $contentType->where('n', 1)->ids()->toArray());
        $this->assertSame(['b', 'a'], $contentType->query()->sortBy('n', SORT_DESC)->ids()->toArray());
        $this->assertSame(1, $contentType->reads);
    }

    public function testItemsAreReadAgainAfterChanges(): void
    {
        $contentType = $this->contentType();
        $contentType->count();

        $contentType->data['c'] = ['n' => 3];
        $contentType->revision = '2';
        $this->assertSame(3, $contentType->count());
        $this->assertSame(2, $contentType->reads);
    }

    public function testItemsAreNotKeptWhenChangesCannotBeDetected(): void
    {
        $contentType = $this->contentType();
        $contentType->revision = null;

        $contentType->count();
        $contentType->count();
        $this->assertSame(2, $contentType->reads);
    }

    public function testQueriesWithoutCacheAlwaysReadTheItems(): void
    {
        $contentType = $this->contentType();

        $contentType->count();
        $contentType->query()->withoutCache()->count();
        $this->assertSame(2, $contentType->reads);
    }

    public function testSelectedFieldsAreCachedWithoutReadingTheItems(): void
    {
        $contentType = $this->contentType(new ArrayCache());
        $contentType->data['a']['x']['y'] = 'z';
        $expected = ['b' => ['n' => 2, 'x.y' => null], 'a' => ['n' => 1, 'x.y' => 'z']];

        $this->assertSame($expected, $contentType->query()->sortBy('n', SORT_DESC)->select('n', 'x.y')->toArray());

        $query = $contentType->query()->sortBy('n', SORT_DESC);
        $this->assertSame($expected, $query->select('n', 'x.y')->toArray());
        $this->assertSame(['a' => $expected['a']], $query->limit(1, 1)->select('n', 'x.y')->toArray());
        $this->assertSame(1, $contentType->reads);

        // Fields can be used by the methods of the collection
        $this->assertSame(['a'], $query->select('x.y')->filterBy('x.y', fn(?string $value): bool => $value === 'z')->keys());
        $this->assertSame(['a', 'b'], $query->select('n')->sortBy('n')->keys());

        // Different fields and ids have their own results
        $this->assertSame(['b' => ['n' => 2], 'a' => ['n' => 1]], $query->select('n')->toArray());
        $this->assertSame(['b', 'a'], $query->ids()->toArray());

        $contentType->data['a']['n'] = 5;
        $contentType->revision = '2';
        $this->assertSame(['a' => ['n' => 5], 'b' => ['n' => 2]], $query->select('n')->toArray());
    }

    public function testOnlyRequestedResultsAreCached(): void
    {
        $contentType = $this->contentType($cache = new ArrayCache());
        $query = $contentType->query()->sortBy('n', SORT_DESC);
        $results = [];

        foreach ([
            fn() => $query->limit(1)->select('n'),
            fn() => $query->limit(1, 1)->ids(),
            fn() => $query->limit(1)->count(),
            $contentType->count(...),
        ] as $callback) {
            $callback();
            $callback();
            $results[] = $cache->count();
        }

        // The number of items does not depend on order and limit
        $this->assertSame([1, 2, 3, 3], $results);
        $this->assertSame(['b' => ['n' => 2]], $query->limit(1)->select('n')->toArray());
        $this->assertSame(['a'], $query->limit(1, 1)->ids()->toArray());
        $this->assertCount(1, $query->limit(1));
        $this->assertSame(1, $contentType->reads);
    }

    public function testItemsAreReadAgainWhenTheyExpire(): void
    {
        $contentType = $this->contentType($cache = new ArrayCache());
        $contentType->expiration = time() + 100;

        $contentType->count();
        $contentType->where('n', 1)->count();
        $this->assertSame(1, $contentType->reads);

        // Items are not kept when they expire, and neither are the results
        $contentType = $this->contentType($cache);
        $contentType->revision = '2';
        $contentType->expiration = time();
        $contentType->count();
        $contentType->count();
        $this->assertSame(2, $contentType->reads);
    }

    public function testCachedResultsDependOnTheContext(): void
    {
        $cache = new ArrayCache();

        foreach (['a', 'b', 'a'] as $context) {
            $contentType = $this->contentType($cache);
            $contentType->context = ['path' => $context];
            $contentType->count();
        }

        $this->assertCount(2, $cache);
    }

    public function testItemsAreFoundById(): void
    {
        $contentType = $this->contentType();

        $this->assertSame('test', $contentType->name());
        $this->assertSame($contentType->data['a'], $contentType->find('a')?->getArrayCopy());
        $this->assertTrue($contentType->has('a'));
        $this->assertFalse($contentType->has('x'));
        $this->assertSame(['a', 'b'], $contentType->all()->keys());
        $this->assertSame($contentType->data['a'], $contentType->query()->first()?->getArrayCopy());
        $this->assertTrue($contentType->where('n', 1)->exists());
        $this->assertNull($contentType->where('n', 5)->first());
    }

    public function testQueriesAreImmutable(): void
    {
        $contentType = $this->contentType();
        $query = $contentType->where('n', 1);

        $query->where('n', 2);
        $query->orWhere('n', 2);
        $query->limit(0);

        $this->assertSame(['a'], $query->ids()->toArray());
        $this->assertSame(['a', 'b'], $query->orWhere('n', 2)->ids()->toArray());
        $this->assertSame(['b'], array_keys(iterator_to_array($query->orWhere('n', 2)->limit(1, 1))));
    }

    public function testValuesOfDifferentTypesAreSorted(): void
    {
        $contentType = $this->contentType();
        $contentType->data = ['a' => ['n' => 'item 10'], 'b' => ['n' => 2.5], 'c' => ['n' => 'Item 9'], 'd' => [], 'e' => ['n' => 2], 'f' => ['n' => true]];

        $this->assertSame(['d', 'f', 'e', 'b', 'c', 'a'], $contentType->query()->sortBy('n')->ids()->toArray());
    }

    public function testInvalidLimitsAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->contentType()->query()->limit(-1);
    }

    private function contentType(?CacheInterface $cache = null): CountingContentType
    {
        return new CountingContentType(['a' => ['n' => 1], 'b' => ['n' => 2]], $cache);
    }
}
