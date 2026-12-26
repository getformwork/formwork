<?php

namespace Formwork\Data\Traits;

/**
 * Counts and iterates over the data of an object
 *
 * @template TData of array<int|string, mixed> = array<int|string, mixed>
 */
trait DataCountableIterator
{
    /** @use DataCountable<TData> */
    use DataCountable;

    /** @use DataIterator<TData> */
    use DataIterator;
}
