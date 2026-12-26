<?php

namespace Formwork\Users\Attributes;

use Attribute;

/**
 * Defines the permission the logged-in user must have to run a controller action or any other route action
 *
 * The name can contain the parameters of the route, like `panel.content.{{type}}.edit`
 *
 * @since 2.4.0
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::TARGET_FUNCTION)]
final readonly class Permission
{
    public function __construct(
        public string $name,
    ) {}
}
