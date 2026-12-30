<?php

namespace Formwork\Content;

use Closure;
use Formwork\Collections\AbstractCollection;
use Formwork\Collections\Criteria;
use Formwork\Content\Exceptions\InvalidContentException;
use Formwork\Fields\Field;
use Formwork\Schemes\Scheme;
use Formwork\Schemes\Schemes;
use Formwork\Utils\Arr;
use InvalidArgumentException;
use IteratorAggregate;
use Psr\Log\LoggerInterface;
use Psr\SimpleCache\CacheInterface;
use Throwable;
use Traversable;
use UnexpectedValueException;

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
 * @implements IteratorAggregate<array-key, mixed>
 */
abstract class ContentType implements IteratorAggregate
{
    /**
     * Time from which the read items may be different even if the revision is the same
     */
    protected ?int $expiration = null;

    /**
     * Data of all the items by ID, as of the last time they were read
     *
     * @var array<string, array<string, mixed>>
     */
    private array $items = [];

    /**
     * Revision the read items belong to
     */
    private ?string $itemsRevision = null;

    /**
     * Errors of the content files found so far by path of the file
     *
     * @var array<string, InvalidContentException>
     */
    private array $errors = [];

    /**
     * Fields used to compare the values by scheme and name, or `null` if the scheme does not have them
     *
     * @var array<string, array<string, Field|null>>
     */
    private array $fields = [];

    /**
     * @param string               $name   Name of the content type, used in its scheme and in the keys of the cache
     * @param CacheInterface|null  $cache  Cache of the query results
     * @param LoggerInterface|null $logger Logger of the problems found in the content
     */
    public function __construct(
        private readonly string $name,
        private readonly Schemes $schemes,
        private readonly ?CacheInterface $cache = null,
        private readonly ?LoggerInterface $logger = null,
    ) {}

    /**
     * Get an item by ID, or return `null` if it does not exist
     *
     * @return TItem|null
     */
    abstract public function find(string $id): ?object;

    /**
     * Get the name of the content type
     */
    public function name(): string
    {
        return $this->name;
    }

    /**
     * Get the scheme of the content type
     */
    public function scheme(): Scheme
    {
        return $this->schemes->get("content.{$this->name}");
    }

    /**
     * Create a query on the items
     *
     * @return Query<TItem, TCollection>
     */
    public function query(): Query
    {
        return new Query($this);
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
     * Count all the items, or only the ones matching the given conditions
     */
    public function count(?Criteria $criteria = null): int
    {
        $criteria ??= new Criteria();

        // The number does not depend on order, limit and offset, so it is cached only once
        return $this->remember(
            ['criteria' => $criteria->toArray(), 'count' => true],
            $criteria->fields(),
            fn(array $items): int => count(Arr::filter($items, fn(array $item): bool => $this->matches($item, $criteria))),
        );
    }

    /**
     * Get the items matching the given conditions, as `Query::get()` does
     *
     * @param array<string, 'asc'|'desc'> $sort Directions by field
     *
     * @return TCollection
     */
    public function get(Criteria $criteria, array $sort = [], ?int $limit = null, int $offset = 0): AbstractCollection
    {
        // PHP converts the numeric keys of arrays to integers
        return $this->collect(array_map(strval(...), array_keys($this->select($criteria, $sort, $limit, $offset))));
    }

    /**
     * Get only some fields of the items matching the given conditions, by ID, as `Query::select()` does
     *
     * @param array<string, 'asc'|'desc'> $sort   Directions by field
     * @param list<string>                $fields
     *
     * @return array<array<string, mixed>>
     */
    public function select(Criteria $criteria, array $sort = [], ?int $limit = null, int $offset = 0, array $fields = []): array
    {
        $query = ['criteria' => $criteria->toArray(), 'sort' => $sort, 'limit' => $limit, 'offset' => $offset, 'fields' => $fields];

        return $this->remember($query, [...$criteria->fields(), ...array_keys($sort), ...$fields], fn(array $items): array => Arr::map(
            array_slice($this->sort(Arr::filter($items, fn(array $item): bool => $this->matches($item, $criteria)), $sort), $offset, $limit, preserve_keys: true),
            fn(array $item): array => array_combine($fields, Arr::map($fields, fn(string $field): mixed => $this->value($item, $field))),
        ));
    }

    /**
     * Iterate over all the items by ID
     */
    public function getIterator(): Traversable
    {
        return $this->all();
    }

    /**
     * Get the errors of the items skipped so far, by path of the content file
     *
     * @return array<string, InvalidContentException>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * Get the collection of the items found, without the ones deleted in the meantime
     *
     * @param array<string> $references IDs of the items, unless the content type finds them in another way
     *
     * @return TCollection
     */
    abstract protected function collect(array $references): AbstractCollection;

    /**
     * Sort items by the given fields
     *
     * @param array<string, array<string, mixed>> $items
     * @param array<string, string>               $sort  Directions by field, `asc` or `desc`
     *
     * @throws UnexpectedValueException If a direction is not valid
     *
     * @return array<string, array<string, mixed>>
     */
    protected function sort(array $items, array $sort): array
    {
        if ($sort === []) {
            return $items;
        }

        $values = Arr::map($items, fn(array $item): array => Arr::map(array_keys($sort), fn(string $field): mixed => $this->sortValue($item, $field)));
        $signs = array_values(Arr::map($sort, static fn(string $direction, string $field): int => match ($direction) {
            'asc'   => 1,
            'desc'  => -1,
            default => throw new UnexpectedValueException(sprintf('Invalid direction "%s" to sort by "%s", "asc" or "desc" expected', $direction, $field)),
        }));

        uksort($items, static function (int|string $a, int|string $b) use ($values, $signs): int {
            foreach ($signs as $i => $sign) {
                if (($result = self::compare($values[$a][$i], $values[$b][$i])) !== 0) {
                    return $sign * $result;
                }
            }
            return 0;
        });

        return $items;
    }

    /**
     * Get the value used to sort an item by a field
     *
     * @param array<string, mixed> $item
     */
    protected function sortValue(array $item, string $field): mixed
    {
        return $this->comparable($item, $field, $this->value($item, $field));
    }

    /**
     * Get the field which defines how the values with the given name are compared, or `null` if they are compared as they are
     *
     * @param array<string, mixed> $item Data of the item, which the field may depend on
     */
    protected function field(array $item, string $name): ?Field
    {
        $scheme = $this->itemScheme($item);

        if ($scheme === null) {
            return null;
        }

        $id = $scheme->id();

        if (!array_key_exists($name, $this->fields[$id] ?? [])) {
            $this->fields[$id][$name] = $scheme->field($name);
        }

        return $this->fields[$id][$name];
    }

    /**
     * Get a value from the data of an item, or the default one if it is missing
     *
     * @param array<string, mixed> $item
     */
    protected function value(array $item, string $name): mixed
    {
        $default = $this->defaults()[$name] ?? null;

        return Arr::get($item, $name, $this->itemScheme($item)?->defaultValue($name, $default) ?? $default);
    }

    /**
     * Get the default values of the keys which are not fields of the scheme of the items
     *
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [];
    }

    /**
     * Read the data of all the items by ID, in their default order
     *
     * If the data may change with time, the expiration must be set
     *
     * @return iterable<string, array<string, mixed>>
     */
    abstract protected function read(): iterable;

    /**
     * Get a string which changes every time the items do
     *
     * @return string|null String, or `null` if the changes cannot be detected, so that the items are always read again
     */
    protected function revision(): ?string
    {
        return null;
    }

    /**
     * Get the data the results of a query depend on, such as the path or the scheme
     *
     * @param list<string> $fields Names of the fields used by the query, or `*` for all of them
     *
     * @return array<string, mixed>
     */
    protected function context(array $fields): array
    {
        return [];
    }

    /**
     * Get the scheme with the fields of an item, or `null` if it has none
     *
     * @param array<string, mixed> $item Data of the item, which the scheme may depend on
     */
    protected function itemScheme(array $item): ?Scheme
    {
        return $this->scheme();
    }

    /**
     * Get a string which changes every time the given schemes do
     *
     * @param array<Scheme> $schemes
     */
    protected function schemesRevision(array $schemes): string
    {
        return hash('sha256', serialize(Arr::map($schemes, static fn(Scheme $scheme): array => $scheme->toArray())));
    }

    /**
     * Find the items with the given references, skipping the ones which are not valid or have been deleted in the meantime
     *
     * @param array<string>           $references
     * @param Closure(string): ?TItem $find       Function getting an item from its reference
     *
     * @return iterable<string, TItem>
     */
    protected function findEach(array $references, Closure $find): iterable
    {
        foreach ($references as $reference) {
            try {
                $item = $find($reference);
            } catch (InvalidContentException $e) {
                $this->addError($e);
                continue;
            }

            if ($item !== null) {
                yield $reference => $item;
            }
        }
    }

    /**
     * Add the error of an item to skip, logging it only once
     */
    protected function addError(InvalidContentException $invalidContentException): void
    {
        $file = $invalidContentException->path();

        if (isset($this->errors[$file])) {
            return;
        }

        $this->errors[$file] = $invalidContentException;

        $this->logWarning('Content skipped: {reason}', ['reason' => $invalidContentException->getMessage()]);
    }

    /**
     * Log a problem found in the content
     *
     * @param array<string, mixed> $context
     */
    protected function logWarning(string $message, array $context): void
    {
        try {
            $this->logger?->warning($message, $context);
        } catch (Throwable) {
            // Invalid content should not bring the site down, even if the log cannot be written
        }
    }

    /**
     * Convert a value to the one to compare, as defined by the type of the field
     *
     * @param array<string, mixed> $item Data of the item the value is compared with, which the type of the field may depend on
     */
    protected function comparable(array $item, string $field, mixed $value): mixed
    {
        $schemeField = $this->field($item, $field);

        return $schemeField !== null ? $schemeField->toComparable($value) : $value;
    }

    /**
     * Check if an item matches the conditions
     *
     * @param array<string, mixed> $item
     */
    private function matches(array $item, Criteria $criteria): bool
    {
        return $criteria->match(
            $item,
            fn(string $field): mixed => $this->value($item, $field),
            fn(string $field, mixed $value): mixed => $this->comparable($item, $field, $value),
        );
    }

    /**
     * Compare two values, also of different types
     */
    private static function compare(mixed $a, mixed $b): int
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

    /**
     * Get the result of a query, from the cache if the items have not changed
     *
     * @template TResult of array<mixed>|int
     *
     * @param array<string, mixed>                                  $query   Data the result depends on, other than the items
     * @param list<string>                                          $fields  Names of the fields used by the query
     * @param Closure(array<string, array<string, mixed>>): TResult $compute Function which gets the result from the data of all the items by ID
     *
     * @return TResult
     */
    private function remember(array $query, array $fields, Closure $compute): array|int
    {
        // The revision is read before the items: if they change in the meantime, the cached result is already outdated
        $revision = $this->revision();

        if ($this->cache === null || $revision === null) {
            return $compute($this->items($revision));
        }

        $query = ['type' => $this->name, ...$this->context($fields), ...$query];
        $key = $this->name . '.' . hash('sha256', serialize($query));

        $cached = $this->cache->get($key);

        if (is_array($cached) && ($cached['revision'] ?? null) === $revision && time() < ($cached['expires'] ?? PHP_INT_MAX)) {
            return $cached['result'];
        }

        $result = $compute($this->items($revision));

        // The query is not read back, it is there to inspect the cache
        $this->cache->set($key, ['query' => $query, 'revision' => $revision, 'expires' => $this->expiration, 'result' => $result]);

        return $result;
    }

    /**
     * Get the data of all the items by ID, which are read only once until they change
     *
     * @param string|null $revision Current revision of the items. If `null` they are always read again
     *
     * @return array<string, array<string, mixed>>
     */
    private function items(?string $revision): array
    {
        if ($revision !== null) {
            $revision .= serialize($this->context(['*']));
        }

        if ($revision === null || $revision !== $this->itemsRevision || time() >= ($this->expiration ?? PHP_INT_MAX)) {
            $this->itemsRevision = null;
            $this->expiration = null;
            $this->items = iterator_to_array($this->read());
            $this->itemsRevision = $revision;
        }

        return $this->items;
    }
}
