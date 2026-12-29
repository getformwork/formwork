<?php

namespace Formwork\Tests\Unit\Content\Fixtures;

use ArrayObject;
use Formwork\App;
use Formwork\Collections\Collection;
use Formwork\Content\ContentType;
use Formwork\Schemes\Scheme;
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

    /**
     * Time from which the items may be different, as found by reading them
     */
    public ?int $nextChange = null;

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
        parent::__construct('test', App::instance()->schemes(), $cache);
    }

    /**
     * @return ArrayObject<string, mixed>|null
     */
    public function find(string $id): ?ArrayObject
    {
        return isset($this->data[$id]) ? new ArrayObject($this->data[$id]) : null;
    }

    protected function collect(array $references): Collection
    {
        $items = [];

        foreach ($references as $id) {
            $items[$id] = new ArrayObject($this->data[$id]);
        }

        return Collection::of(ArrayObject::class, $items, associative: true);
    }

    protected function revision(): ?string
    {
        return $this->revision;
    }

    protected function context(array $fields): array
    {
        return $this->context;
    }

    protected function itemScheme(array $item): ?Scheme
    {
        return null;
    }

    protected function read(): iterable
    {
        $this->reads++;
        $this->expiration = $this->nextChange;
        yield from $this->data;
    }
}
