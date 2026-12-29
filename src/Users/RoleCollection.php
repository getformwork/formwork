<?php

namespace Formwork\Users;

use Formwork\Collections\AbstractCollection;
use Formwork\Collections\Attributes\Collection;

/**
 * Groups the user roles defined on the site
 *
 * @extends AbstractCollection<Role>
 */
#[Collection(dataType: Role::class, associative: true, mutable: true)]
class RoleCollection extends AbstractCollection {}
