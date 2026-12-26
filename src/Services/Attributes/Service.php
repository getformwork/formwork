<?php

namespace Formwork\Services\Attributes;

use Attribute;

/**
 * Name of the service to inject in a parameter
 */
#[Attribute(Attribute::TARGET_PARAMETER)]
class Service
{
    public function __construct(
        public readonly string $name,
    ) {}
}
