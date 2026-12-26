<?php

namespace Formwork\Tests\Unit\Collections;

use DateTimeImmutable;
use Formwork\Collections\Criteria;
use Formwork\Tests\TestCase;
use Formwork\Utils\Arr;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(Criteria::class)]
final class CriteriaTest extends TestCase
{
    private const array DATA = [
        'title'  => 'Hello world',
        'views'  => 10,
        'rating' => 4.0,
        'code'   => '10',
        'draft'  => false,
        'empty'  => null,
        'tags'   => ['php', 'cms'],
        'author' => ['name' => 'Ada'],
    ];

    #[DataProvider('provideConditions')]
    public function testConditionsAreMatched(bool $expected, string $field, string $operator, mixed $value): void
    {
        $this->assertSame($expected, $this->isMatching(new Criteria()->where($field, $operator, $value), self::DATA));
    }

    /**
     * @return iterable<array{bool, string, string, mixed}>
     */
    public static function provideConditions(): iterable
    {
        yield [true, 'views', '=', 10];
        yield [true, 'views', '=', 10.0];
        yield [true, 'views', '==', 10];
        yield [false, 'views', '==', '10'];
        yield [true, 'rating', '=', 4];
        yield [false, 'views', '=', '10'];
        yield [false, 'draft', '=', null];
        yield [true, 'missing', '=', null];
        yield [true, 'author.name', '=', 'Ada'];
        yield [true, 'views', '!=', 11];
        yield [true, 'missing', '!=', 1];
        yield [true, 'views', '>', 9];
        yield [false, 'views', '>', 10];
        yield [true, 'views', '>=', 10];
        yield [true, 'views', '<', 10.5];
        yield [true, 'views', '<=', 10];
        yield [false, 'missing', '<', 5];
        yield [false, 'title', '>', 5];
        // Strings are never compared as numbers
        yield [true, 'code', '<', '9'];
        yield [true, 'views', 'in', [1, 10]];
        yield [false, 'views', 'in', ['10']];
        yield [true, 'views', 'not in', [1, 2]];
        yield [true, 'tags', 'contains', 'php'];
        yield [false, 'tags', 'contains', 'ph'];
        yield [true, 'title', 'contains', 'world'];
        yield [false, 'views', 'contains', 1];
        yield [true, 'tags', 'not contains', 'js'];
        yield [true, 'title', 'starts with', 'Hello'];
        yield [true, 'title', 'ends with', 'world'];
        yield [false, 'views', 'starts with', '1'];
        yield [true, 'empty', 'exists', true];
        yield [true, 'missing', 'exists', false];
        yield [false, 'missing', 'exists', true];
    }

    public function testAndTakesPrecedenceOverOr(): void
    {
        $criteria = new Criteria()->where('views', 10)->where('draft', true)->orWhere('title', 'Hello world');
        $this->assertTrue($this->isMatching($criteria, self::DATA));

        $criteria = new Criteria()->where('views', 10)->orWhere('title', 'Hello world')->where('draft', true);
        $this->assertTrue($this->isMatching($criteria, self::DATA));

        $criteria = new Criteria()->where('views', 11)->orWhere('title', 'Hello world')->where('draft', true);
        $this->assertFalse($this->isMatching($criteria, self::DATA));
    }

    public function testConditionsCanBeGrouped(): void
    {
        $criteria = new Criteria()
            ->where('draft', true)
            ->where(fn(Criteria $criteria) => $criteria->where('views', 10)->orWhere('views', 11));

        $this->assertFalse($this->isMatching($criteria, self::DATA));
        $this->assertTrue($this->isMatching($criteria, ['draft' => true, 'views' => 11]));
    }

    public function testEmptyCriteriaMatchEverything(): void
    {
        $this->assertTrue($this->isMatching(new Criteria(), []));
    }

    public function testEqualityHasTheSameOperatorHoweverItIsWritten(): void
    {
        $this->assertSame(new Criteria()->where('views', 10)->toArray(), new Criteria()->where('views', '==', 10)->toArray());
    }

    public function testNullCanBeUsedAsValue(): void
    {
        $this->assertTrue($this->isMatching(new Criteria()->where('empty', null), self::DATA));
    }

    /**
     * @param list<mixed> $arguments
     */
    #[DataProvider('provideInvalidArguments')]
    public function testInvalidConditionsAreRejected(array $arguments): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Criteria()->where(...$arguments);
    }

    /**
     * @return iterable<string, array{list<mixed>}>
     */
    public static function provideInvalidArguments(): iterable
    {
        yield 'missing value' => [['views']];
        yield 'unknown operator' => [['views', '~', 1]];
        yield 'in without array' => [['views', 'in', 1]];
        yield 'object' => [['date', '>', new DateTimeImmutable()]];
    }

    public function testValuesAreConvertedBeforeBeingCompared(): void
    {
        $convert = static fn(string $field, mixed $value): mixed => match ($field) {
            'views' => is_numeric($value) ? $value + 0 : null,
            'tags'  => array_map(static fn(mixed $item): string => is_scalar($item) ? strtolower((string) $item) : '', (array) $value),
            default => $value,
        };
        $item = ['views' => '10', 'tags' => ['PHP', 'cms']];

        $this->assertTrue(new Criteria()->where('views', 10)->match($item, static fn(string $field): mixed => $item[$field], $convert));
        $this->assertTrue(new Criteria()->where('views', '<', '11')->match($item, static fn(string $field): mixed => $item[$field], $convert));
        $this->assertTrue(new Criteria()->where('views', 'in', ['9', '10'])->match($item, static fn(string $field): mixed => $item[$field], $convert));
        $this->assertTrue(new Criteria()->where('tags', 'contains', 'Php')->match($item, static fn(string $field): mixed => $item[$field], $convert));
        $this->assertFalse(new Criteria()->where('tags', 'not contains', 'CMS')->match($item, static fn(string $field): mixed => $item[$field], $convert));
        $this->assertTrue(new Criteria()->where('tags', ['php', 'CMS'])->match($item, static fn(string $field): mixed => $item[$field], $convert));
    }

    public function testUsedFieldsAreKnown(): void
    {
        $criteria = new Criteria()
            ->where('a', 1)
            ->orWhere(static fn(Criteria $criteria) => $criteria->where('b.c', 2)->where('a', 3))
            ->where('d', 'exists', true);

        $this->assertSame(['a', 'b.c', 'd'], $criteria->fields());
        $this->assertSame([], new Criteria()->fields());
    }

    /**
     * @param array<string, mixed> $item
     */
    private function isMatching(Criteria $criteria, array $item): bool
    {
        return $criteria->match(
            $item,
            static fn(string $field): mixed => Arr::get($item, $field),
            static fn(string $field, mixed $value): mixed => $value,
        );
    }
}
