<?php

namespace Formwork\Content;

use Closure;
use Formwork\Collections\AbstractCollection;
use Formwork\Utils\Arr;
use InvalidArgumentException;
use IteratorAggregate;
use LogicException;
use Psr\SimpleCache\CacheInterface;

/**
 * Represents a type of content: a named set of items which can be found and queried
 *
 * Queries work on arrays with the data of the items, so that these are created only when they are returned.
 *
 * @since 3.0.0
 *
 * @template TItem of object
 * @template TCollection of AbstractCollection<mixed>
 *
 * @implements IteratorAggregate<string, TItem>
 */
abstract class ContentType implements IteratorAggregate
{
    /**
     * Data of all the items by id, as of the last time they were read
     *
     * @var array<string, array<string, mixed>>
     */
    private array $items = [];

    /**
     * Revision the read items belong to
     */
    private ?string $itemsRevision = null;

    /**
     * Time from which the read items may be different even if the revision is the same
     */
    private ?int $itemsExpiration = null;

    /**
     * @param string              $name  Name of the content type, used in the keys of the cache
     * @param CacheInterface|null $cache Cache of the query results
     */
    public function __construct(
        private readonly string $name,
        protected readonly ?CacheInterface $cache = null,
    ) {}

    /**
     * Get an item by id, or return `null` if it does not exist
     *
     * @return TItem|null
     */
    abstract public function find(string $id): ?object;

    /**
     * Get the collection of the items found by a query, without the ones deleted in the meantime
     *
     * @internal
     *
     * @param array<string> $references Ids of the items, unless the query has its own references to them
     *
     * @return TCollection
     */
    abstract public function collect(array $references): AbstractCollection;

    /**
     * Get a string which changes every time the items do
     *
     * If `null` is returned the changes cannot be detected reliably at the moment, so nothing is cached
     *
     * @internal
     */
    abstract public function revision(): ?string;

    /**
     * Get the data the given fields depend on, other than the ones of the items, e.g. a language or a path
     *
     * The results of a query are cached apart if these data are different
     *
     * @internal
     *
     * @param list<string> $fields Names of the fields, or `*` for all of them
     *
     * @return array<string, mixed>
     */
    abstract public function context(array $fields): array;

    /**
     * Get the name of the content type
     */
    public function name(): string
    {
        return $this->name;
    }

    /**
     * Return whether an item exists
     */
    public function has(string $id): bool
    {
        return $this->find($id) !== null;
    }

    /**
     * Create a query on the items
     *
     * @return Query<TItem, TCollection>
     */
    public function query(): Query
    {
        return new Query($this, $this->cache);
    }

    /**
     * Create a query with a condition
     *
     * @param Closure(Criteria): mixed|string $field        Field name, also in dot notation, or closure used to group conditions
     * @param mixed                           ...$condition Operator and value, or only the value to compare with `=`
     *
     * @throws InvalidArgumentException If the condition is not valid
     *
     * @return Query<TItem, TCollection>
     */
    public function where(string|Closure $field, mixed ...$condition): Query
    {
        return $this->query()->where($field, ...$condition);
    }

    /**
     * Get all the items
     *
     * @return TCollection
     */
    public function all(): AbstractCollection
    {
        return $this->query()->get();
    }

    /**
     * Count all the items
     */
    public function count(): int
    {
        return $this->query()->count();
    }

    /**
     * Content types are not collections: without this method iterating them would give no items without any error
     *
     * @throws LogicException Always
     */
    public function getIterator(): never
    {
        throw new LogicException(sprintf('The content type "%s" cannot be iterated, get its items with all() or with a query', $this->name));
    }

    /**
     * Get the data of all the items by id, which are read only once until they change
     *
     * @internal
     *
     * @param string|null $revision Current revision of the items. If `null` they are always read again
     *
     * @return array<string, array<string, mixed>>
     */
    public function items(?string $revision): array
    {
        if ($revision === null) {
            return iterator_to_array($this->read());
        }

        $revision .= serialize($this->context(['*']));

        if ($revision !== $this->itemsRevision || time() >= ($this->itemsExpiration ?? PHP_INT_MAX)) {
            $this->items = iterator_to_array($this->read());
            $this->itemsRevision = $revision;
            $this->itemsExpiration = $this->expiration(['*']);
        }

        return $this->items;
    }

    /**
     * Get the value of a field of an item, which can be also one computed only when it is used
     *
     * @internal
     *
     * @param array<string, mixed> $item
     */
    public function value(array $item, string $field): mixed
    {
        return Arr::get($item, $field);
    }

    /**
     * Convert a value of a field to the one to compare with the other ones
     *
     * @internal
     *
     * @param array<string, mixed> $item Data of the item the value is compared with, which the type of the field may depend on
     */
    public function comparable(array $item, string $field, mixed $value): mixed
    {
        return $value;
    }

    /**
     * Get the value used to sort an item by a field
     *
     * @internal
     *
     * @param array<string, mixed> $item
     */
    public function sortValue(array $item, string $field): mixed
    {
        return $this->comparable($item, $field, $this->value($item, $field));
    }

    /**
     * Get the order of the items of a query which does not have its own, with the direction by field
     *
     * If empty the items are in the order they are read
     *
     * @internal
     *
     * @return array<string, \SORT_ASC|\SORT_DESC>
     */
    public function defaultSort(): array
    {
        return [];
    }

    /**
     * Get the time from which the values of the given fields may be different from the last ones read, even if the items don't change
     *
     * @internal
     *
     * @param list<string> $fields Names of the fields, or `*` for all of them
     */
    public function expiration(array $fields): ?int
    {
        return null;
    }

    /**
     * Read the data of all the items by id, in their default order
     *
     * @return iterable<string, array<string, mixed>>
     */
    abstract protected function read(): iterable;

    /**
     * Get only the default values which can be used in queries
     *
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    protected function withoutObjects(array $values): array
    {
        return Arr::filter($values, static fn(mixed $value): bool => array_all(
            is_array($value) ? Arr::flatten($value) : [$value],
            static fn(mixed $item): bool => $item === null || is_scalar($item),
        ));
    }
}
