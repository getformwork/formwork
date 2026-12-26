<?php

namespace Formwork\Data\Attributes;

use Attribute;

/**
 * Marks a property or a method as the one which gives the value of a data key
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_METHOD)]
class Getter
{
    /**
     * @param non-empty-string|null $key
     * @param bool                  $export Whether to include the value when the data are converted to an array
     */
    public function __construct(
        public readonly ?string $key = null,
        public readonly bool $export = true,
    ) {}
}
