<?php

namespace Formwork\Content;

use Closure;
use Countable;
use Formwork\Collections\AbstractCollection;
use Formwork\Collections\Collection;
use Formwork\Schemes\Scheme;
use Formwork\Utils\Arr;
use InvalidArgumentException;
use IteratorAggregate;
use Psr\SimpleCache\CacheInterface;
use Traversable;
use UnexpectedValueException;

/**
 * Finds, sorts and counts the items of a content type which match some conditions
 *
 * Values are compared after being converted by the corresponding fields, so dates can be given in any format
 * accepted by their field and `true` corresponds to any value which means it.
 *
 * Queries are immutable: each method returns a new one, so they can be reused.
 * They can be iterated without calling `get()`, but the items are found again each time.
 *
 * Only what is requested is cached: the ids of the items, the fields given to `select()` or their number,
 * within limit and offset.
 *
 * @since 3.0.0
 *
 * @template TItem of object
 * @template TCollection of AbstractCollection<mixed>
 *
 * @implements IteratorAggregate<array-key, mixed>
 *
 * @phpstan-type QueryData array{
 *     criteria: list<mixed>,
 *     sort?: array<string, int>,
 *     limit?: int|null,
 *     offset?: int,
 *     fields?: list<string>,
 *     count?: bool
 * }
 */
class Query implements Countable, IteratorAggregate
{
    /**
     * Conditions the items have to match
     */
    private Criteria $criteria;

    /**
     * Fields used to sort the items and their direction
     *
     * @var array<string, \SORT_ASC|\SORT_DESC>
     */
    private array $sort = [];

    /**
     * Maximum number of items, or `null` to get them all
     */
    private ?int $limit = null;

    /**
     * Number of items to skip
     */
    private int $offset = 0;

    /**
     * Whether the cache is used
     */
    private bool $cached = true;

    /**
     * @param ContentType<TItem, TCollection> $contentType
     */
    public function __construct(
        private readonly ContentType $contentType,
        private readonly ?CacheInterface $cache = null,
    ) {
        $this->criteria = new Criteria();
    }

    public function __clone()
    {
        $this->criteria = clone $this->criteria;
    }

    /**
     * Get an order from the option of a scheme which has `asc` or `desc` by field
     *
     * @internal
     *
     * @throws UnexpectedValueException If a direction is not valid
     *
     * @return array<string, \SORT_ASC|\SORT_DESC>
     */
    public static function sortFromScheme(Scheme $scheme, string $option): array
    {
        return Arr::map($scheme->options()->get($option, []), static fn(mixed $direction, string $field): int => match ($direction) {
            'asc'   => SORT_ASC,
            'desc'  => SORT_DESC,
            default => throw new UnexpectedValueException(sprintf('Invalid option "%s.%s" in the scheme "%s", "asc" or "desc" expected', $option, $field, $scheme->id())),
        });
    }

    /**
     * Add a condition which must be matched along with the previous ones
     *
     * @param Closure(Criteria): mixed|string $field        Field name, also in dot notation, or closure used to group conditions
     * @param mixed                           ...$condition Operator and value, or only the value to compare with `=`
     *
     * @see Criteria::where()
     */
    public function where(string|Closure $field, mixed ...$condition): static
    {
        $query = clone $this;
        $query->criteria->where($field, ...$condition);
        return $query;
    }

    /**
     * Add a condition which is an alternative to the previous ones
     *
     * @param Closure(Criteria): mixed|string $field        Field name, also in dot notation, or closure used to group conditions
     * @param mixed                           ...$condition Operator and value, or only the value to compare with `=`
     *
     * @see Criteria::orWhere()
     */
    public function orWhere(string|Closure $field, mixed ...$condition): static
    {
        $query = clone $this;
        $query->criteria->orWhere($field, ...$condition);
        return $query;
    }

    /**
     * Sort the items by a field, after the ones already given. By default items have the order of the content type
     *
     * @param \SORT_ASC|\SORT_DESC $direction
     */
    public function sortBy(string $field, int $direction = SORT_ASC): static
    {
        // @phpstan-ignore function.alreadyNarrowedType
        if (!in_array($direction, [SORT_ASC, SORT_DESC], true)) {
            throw new InvalidArgumentException(sprintf(
                '%s() only accepts SORT_ASC and SORT_DESC as "direction" option',
                __METHOD__,
            ));
        }

        $query = clone $this;
        $query->sort[$field] = $direction;
        return $query;
    }

    /**
     * Limit the number of items
     */
    public function limit(int $limit, int $offset = 0): static
    {
        if ($limit < 0 || $offset < 0) {
            throw new InvalidArgumentException('Limit and offset must not be negative');
        }

        $query = clone $this;
        $query->limit = $limit;
        $query->offset = $offset;
        return $query;
    }

    /**
     * Evaluate the query without using the cache, always reading the items again
     */
    public function withoutCache(): static
    {
        $query = clone $this;
        $query->cached = false;
        return $query;
    }

    /**
     * Get the matching items by id
     *
     * @return TCollection
     */
    public function get(): AbstractCollection
    {
        return $this->contentType->collect($this->references());
    }

    /**
     * Iterate over the matching items by id
     */
    public function getIterator(): Traversable
    {
        return $this->get();
    }

    /**
     * Get only some fields of the matching items, by id
     *
     * Unlike `get()`, values are cached too, so the items are not read again. They are the ones in the data, not converted
     * by the fields. Missing fields are `null`
     *
     * @return Collection<array<string, mixed>>
     */
    public function select(string ...$fields): Collection
    {
        $fields = array_values($fields);

        $rows = $this->remember($this->describe() + ['fields' => $fields], function (array $items) use ($fields): array {
            $rows = [];

            foreach ($this->evaluate($items) as $id) {
                $values = Arr::map($fields, fn(string $field): mixed => $this->contentType->value($items[$id], $field));
                $rows[$id] = array_combine($fields, $values);
            }

            return $rows;
        });

        return Collection::of('array', $rows, associative: true);
    }

    /**
     * Get the first matching item
     *
     * @return TItem|null
     */
    public function first(): ?object
    {
        return $this->limit(min(1, $this->limit ?? 1), $this->offset)->get()->first();
    }

    /**
     * Get the ids of the matching items
     *
     * @return Collection<string>
     */
    public function ids(): Collection
    {
        return Collection::of('string', $this->remember($this->describe(), $this->evaluate(...)));
    }

    /**
     * Count the matching items within limit and offset
     */
    public function count(): int
    {
        // The number of all the items is cached, as it is the same for any order, limit and offset
        $count = $this->remember(
            ['criteria' => $this->criteria->toArray(), 'count' => true],
            fn(array $items): int => count(Arr::filter($items, $this->matches(...))),
        );

        return max(0, min($count - $this->offset, $this->limit ?? PHP_INT_MAX));
    }

    /**
     * Return whether any item matches the query within limit and offset
     */
    public function exists(): bool
    {
        return $this->count() > 0;
    }

    /**
     * Get the data the matching items depend on
     *
     * @internal
     *
     * @return array{criteria: list<mixed>, sort: array<string, int>, limit: int|null, offset: int}
     */
    public function describe(): array
    {
        return [
            'criteria' => $this->criteria->toArray(),
            'sort'     => $this->sort(),
            'limit'    => $this->limit,
            'offset'   => $this->offset,
        ];
    }

    /**
     * Get the strings which the content type finds the matching items by, that is their ids
     *
     * @return list<string>
     */
    protected function references(): array
    {
        return $this->ids()->values();
    }

    /**
     * Get a result from the cache, or compute it from the items if they have changed
     *
     * @template TResult of array<mixed>|int
     *
     * @param QueryData                                             $query   Data the result depends on, other than the items
     * @param Closure(array<string, array<string, mixed>>): TResult $compute
     *
     * @return TResult
     */
    private function remember(array $query, Closure $compute): array|int
    {
        // The revision is read before the items: if they change in the meantime, the cached result is already outdated
        $revision = $this->cached ? $this->contentType->revision() : null;

        if ($this->cache === null || $revision === null) {
            return $compute($this->contentType->items($revision));
        }

        $fields = [...$this->criteria->fields(), ...array_keys($query['sort'] ?? []), ...$query['fields'] ?? []];
        $query = [
            'type' => $this->contentType->name(),
            ...$this->contentType->context($fields),
            ...$query,
        ];
        $key = $this->contentType->name() . '.' . hash('sha256', serialize($query));

        $cached = $this->cache->get($key);

        if (is_array($cached) && ($cached['revision'] ?? null) === $revision && time() < ($cached['expires'] ?? PHP_INT_MAX)) {
            return $cached['result'];
        }

        $items = $this->contentType->items($revision);
        $expires = $this->contentType->expiration($fields);
        $result = $compute($items);

        // The query is not read back, it is there to inspect the cache
        $this->cache->set($key, ['query' => $query, 'revision' => $revision, 'expires' => $expires, 'result' => $result]);

        return $result;
    }

    /**
     * Return whether an item matches the conditions
     *
     * @param array<string, mixed> $item
     */
    private function matches(array $item): bool
    {
        return $this->criteria->match(
            $item,
            fn(string $field): mixed => $this->contentType->value($item, $field),
            fn(string $field, mixed $value): mixed => $this->contentType->comparable($item, $field, $value),
        );
    }

    /**
     * Find the matching items within limit and offset
     *
     * @param array<string, array<string, mixed>> $items
     *
     * @return list<string>
     */
    private function evaluate(array $items): array
    {
        $matches = [];
        $sort = $this->sort();

        foreach ($items as $id => $item) {
            if ($this->matches($item)) {
                $matches[$id] = Arr::map(array_keys($sort), fn(string $field): mixed => $this->contentType->sortValue($item, $field));
            }
        }

        if ($sort !== []) {
            $directions = array_values($sort);

            uasort($matches, function (array $a, array $b) use ($directions): int {
                foreach ($directions as $i => $direction) {
                    if (($result = $this->compare($a[$i], $b[$i])) !== 0) {
                        return $direction === SORT_ASC ? $result : -$result;
                    }
                }
                return 0;
            });
        }

        // PHP converts the numeric keys of arrays to integers
        return array_values(Arr::map(array_slice(array_keys($matches), $this->offset, $this->limit), static fn(int|string $id): string => (string) $id));
    }

    /**
     * Get the order of the items, which is the one of the content type if none is given
     *
     * @return array<string, \SORT_ASC|\SORT_DESC>
     */
    private function sort(): array
    {
        return $this->sort !== [] ? $this->sort : $this->contentType->defaultSort();
    }

    /**
     * Compare two values of any type: different types are sorted as null, booleans, numbers, strings and arrays
     */
    private function compare(mixed $a, mixed $b): int
    {
        $rank = static fn(mixed $value): int => match (true) {
            $value === null                    => 0,
            is_bool($value)                    => 1,
            is_int($value) || is_float($value) => 2,
            is_string($value)                  => 3,
            default                            => 4,
        };

        return match (true) {
            $rank($a) !== $rank($b)        => $rank($a) <=> $rank($b),
            is_string($a) && is_string($b) => strnatcasecmp($a, $b),
            default                        => $a <=> $b,
        };
    }
}
