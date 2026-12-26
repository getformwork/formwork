<?php

namespace Formwork\Data\Attributes;

use Attribute;

/**
 * Marks a property or a method as the one which sets the value of a data key
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_METHOD)]
class Setter
{
    /**
     * @param non-empty-string|null $key
     */
    public function __construct(
        public readonly ?string $key = null,
    ) {}
}
