<?php

namespace Formwork\Data\Contracts;

/**
 * Interface for objects which can be converted to an array and created from it
 */
interface ArraySerializable extends Arrayable
{
    /**
     * Create an instance from an array
     *
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self;
}
