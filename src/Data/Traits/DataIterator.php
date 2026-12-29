<?php

namespace Formwork\Data\Traits;

use ArrayIterator;
use IteratorAggregate;
use Traversable;

/**
 * Iterates over the data of an object
 *
 * @phpstan-require-implements IteratorAggregate
 *
 * @template TData of array<int|string, mixed> = array<int|string, mixed>
 */
trait DataIterator
{
    /**
     * @var TData
     */
    protected array $data = [];

    /**
     * Get an iterator over the data, a different one for each loop so that they can be nested
     *
     * @internal
     *
     * @return Traversable<key-of<TData>, value-of<TData>>
     */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->data);
    }
}
