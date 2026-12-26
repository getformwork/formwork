<?php

namespace Formwork\Data\Traits;

use Countable;

/**
 * Implementation of `Countable` on the data
 *
 * @phpstan-require-implements Countable
 *
 * @template TData of array<int|string, mixed> = array<int|string, mixed>
 */
trait DataCountable
{
    /**
     * @var TData
     */
    protected array $data = [];

    /**
     * Get the number of data items
     */
    public function count(): int
    {
        return count($this->data);
    }
}
