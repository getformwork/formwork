<?php

namespace Formwork\Forms;

use Countable;
use Formwork\Data\Contracts\Arrayable;
use Formwork\Data\Traits\DataArrayable;
use Formwork\Data\Traits\DataCountableIterator;
use Formwork\Data\Traits\DataMultipleGetter;
use IteratorAggregate;

/**
 * Holds the values submitted through a form
 *
 * @implements IteratorAggregate<array-key, mixed>
 *
 * @since 2.3.0
 */
class FormData implements Arrayable, Countable, IteratorAggregate
{
    use DataArrayable;
    use DataCountableIterator;
    use DataMultipleGetter;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(array $data)
    {
        $this->data = $data;
    }

    /**
     * Check if there is no data
     */
    public function isEmpty(): bool
    {
        return count($this) === 0;
    }
}
