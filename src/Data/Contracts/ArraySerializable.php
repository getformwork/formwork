<?php

namespace Formwork\Data\Contracts;

/**
 * Interface for objects which can be converted to an array and created from it
 */
interface ArraySerializable extends Arrayable
{
    /**
     * Create instance from array
     *
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self;
}
