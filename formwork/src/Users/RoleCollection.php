<?php

namespace Formwork\Users;

use Formwork\Collections\AbstractCollection;

/**
 * @extends AbstractCollection<Role>
 */
class RoleCollection extends AbstractCollection
{
    protected bool $associative = true;

    protected ?string $dataType = Role::class;

    protected bool $mutable = true;
}
