<?php

namespace Formwork\Http;

use Countable;
use Formwork\Data\Contracts\Arrayable;
use Formwork\Data\Traits\DataArrayable;
use Formwork\Data\Traits\DataCountableIterator;
use Formwork\Data\Traits\DataMultipleGetter;
use Iterator;

/**
 * Reads the values sent with a request, such as query or POST data
 *
 * @implements Iterator<array-key, mixed>
 *
 * @template TData of array<string, mixed> = array<string, mixed>
 */
class RequestData implements Arrayable, Countable, Iterator
{
    use DataArrayable;

    /** @use DataCountableIterator<TData> */
    use DataCountableIterator;

    /** @use DataMultipleGetter<TData> */
    use DataMultipleGetter;

    /**
     * @param TData $data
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
