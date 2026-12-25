<?php

namespace Formwork\Tests\Unit\Content\Fixtures;

use ArrayObject;
use Formwork\Collections\Collection;
use Formwork\Content\ContentType;
use Formwork\Content\Query;
use Psr\SimpleCache\CacheInterface;

/**
 * Content type in memory which counts how many times all the items are read
 *
 * @extends ContentType<ArrayObject<string, mixed>, Collection<ArrayObject<string, mixed>>>
 */
final class CountingContentType extends ContentType
{
    public int $reads = 0;

    public ?string $revision = '1';

    public ?int $expiration = null;

    /**
     * @var array<string, mixed>
     */
    public array $context = [];

    /**
     * @param array<string, array<string, mixed>> $data
     */
    public function __construct(
        public array $data,
        ?CacheInterface $cache = null,
    ) {
        parent::__construct('test', $cache);
    }

    /**
     * @return ArrayObject<string, mixed>|null
     */
    public function find(string $id): ?ArrayObject
    {
        return isset($this->data[$id]) ? new ArrayObject($this->data[$id]) : null;
    }

    public function revision(): ?string
    {
        return $this->revision;
    }

    public function context(array $fields): array
    {
        return $this->context;
    }

    public function expiration(array $fields): ?int
    {
        return $this->expiration;
    }

    public function collect(Query $query): Collection
    {
        $items = [];

        foreach ($query->ids() as $id) {
            $items[$id] = new ArrayObject($this->data[$id]);
        }

        return Collection::of(ArrayObject::class, $items, associative: true);
    }

    protected function read(): iterable
    {
        $this->reads++;
        yield from $this->data;
    }
}
