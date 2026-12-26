<?php

namespace Formwork\Collections\Attributes;

use Attribute;

/**
 * Type of data and behavior of the collections of a class
 *
 * Options which are not given are inherited from the parent class. By default, collections are untyped,
 * non-associative and immutable
 *
 * @since 3.0.0
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Collection
{
    /**
     * @param string|null $dataType    Type constraint for collection items, `mixed` to accept any value
     * @param bool|null   $associative Whether the collection is associative
     * @param bool|null   $mutable     Whether the collection is mutable
     */
    public function __construct(
        public ?string $dataType = null,
        public ?bool $associative = null,
        public ?bool $mutable = null,
    ) {}
}
