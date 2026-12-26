<?php

namespace Formwork\Collections\Attributes;

use Attribute;

/**
 * Type of data and behavior of the collections of a class
 *
 * Classes without the attribute use the one of the closest parent class which has it
 *
 * @since 3.0.0
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Collection
{
    /**
     * @param string|null $dataType    Type constraint for collection items
     * @param bool        $associative Whether the collection is associative
     * @param bool        $mutable     Whether the collection is mutable
     */
    public function __construct(
        public ?string $dataType = null,
        public bool $associative = false,
        public bool $mutable = false,
    ) {}
}
