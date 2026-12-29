<?php

namespace Formwork\Data\Contracts;

/**
 * Interface for objects which can be converted to an array
 */
interface Arrayable
{
    /**
     * Return an array containing data
     *
     * @return array<mixed>
     */
    public function toArray(): array;
}
