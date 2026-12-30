<?php

namespace Formwork\Content;

use Closure;
use Countable;
use Formwork\Collections\AbstractCollection;
use Formwork\Collections\Collection;
use Formwork\Collections\Criteria;
use InvalidArgumentException;
use IteratorAggregate;
use Traversable;

/**
 * Finds, sorts and counts the items of a content type which match some conditions
 *
 * Values are compared after being converted by their fields. Queries are immutable: each method returns a new one
 *
 * @since 3.0.0
 *
 * @template TItem of object
 * @template TCollection of AbstractCollection<mixed>
 *
 * @implements IteratorAggregate<array-key, mixed>
 */
class Query implements Countable, IteratorAggregate
{
    /**
     * Fields used to sort the items and their direction
     *
     * @var array<string, 'asc'|'desc'>
     */
    protected array $sort = [];

    /**
     * Conditions the items have to match
     */
    private Criteria $criteria;

    /**
     * Maximum number of items, or `null` to get them all
     */
    private ?int $limit = null;

    /**
     * Number of items to skip
     */
    private int $offset = 0;

    /**
     * @param ContentType<TItem, TCollection> $contentType
     * @param array<string, 'asc'|'desc'>     $defaultSort Order of the items if none is given, with the direction by field
     */
    public function __construct(
        private readonly ContentType $contentType,
        private readonly array $defaultSort = [],
    ) {
        $this->criteria = new Criteria();
    }

    public function __clone()
    {
        $this->criteria = clone $this->criteria;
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
     * Sort the items by a field, after the ones already given
     *
     * @param SORT_ASC|SORT_DESC $direction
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
        $query->sort[$field] = $direction === SORT_ASC ? 'asc' : 'desc';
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
     * Get the matching items by ID
     *
     * @return TCollection
     */
    public function get(): AbstractCollection
    {
        return $this->contentType->get($this->criteria, $this->sort ?: $this->defaultSort, $this->limit, $this->offset);
    }

    /**
     * Iterate over the matching items by ID
     */
    public function getIterator(): Traversable
    {
        return $this->get();
    }

    /**
     * Get only some fields of the matching items, by ID
     *
     * Values are the ones in the data, not converted by the fields
     *
     * @return Collection<array<string, mixed>>
     */
    public function select(string ...$fields): Collection
    {
        return Collection::of('array', $this->rows(array_values($fields)), associative: true);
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
     * Get the IDs of the matching items
     *
     * @return Collection<string>
     */
    public function ids(): Collection
    {
        // PHP converts the numeric keys of arrays to integers
        return Collection::of('string', array_map(strval(...), array_keys($this->rows([]))));
    }

    /**
     * Count the matching items within limit and offset
     */
    public function count(): int
    {
        $count = $this->contentType->count($this->criteria);

        return max(0, min($count - $this->offset, $this->limit ?? PHP_INT_MAX));
    }

    /**
     * Get the given fields of the matching items by ID
     *
     * @param list<string> $fields
     *
     * @return array<array<string, mixed>>
     */
    private function rows(array $fields): array
    {
        return $this->contentType->select($this->criteria, $this->sort ?: $this->defaultSort, $this->limit, $this->offset, $fields);
    }
}
