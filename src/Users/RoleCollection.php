<?php

namespace Formwork\Users;

use Formwork\Collections\AbstractCollection;
use Formwork\Collections\Attributes\Collection;

/**
 * @extends AbstractCollection<Role>
 */
#[Collection(dataType: Role::class, associative: true, mutable: true)]
class RoleCollection extends AbstractCollection {}
