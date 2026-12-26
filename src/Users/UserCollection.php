<?php

namespace Formwork\Users;

use Formwork\Collections\AbstractCollection;
use Formwork\Collections\Attributes\Collection;

/**
 * Users by username
 *
 * @extends AbstractCollection<User>
 */
#[Collection(dataType: User::class, associative: true, mutable: true)]
class UserCollection extends AbstractCollection {}
