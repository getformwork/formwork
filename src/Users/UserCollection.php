<?php

namespace Formwork\Users;

use Formwork\Collections\AbstractCollection;

/**
 * Users by username
 *
 * @extends AbstractCollection<User>
 */
class UserCollection extends AbstractCollection
{
    protected bool $associative = true;

    protected ?string $dataType = User::class;

    protected bool $mutable = true;
}
