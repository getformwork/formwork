<?php

namespace Formwork\Users\Exceptions;

use Formwork\Translations\Exceptions\TranslatedException;

/**
 * Thrown when a username belongs to another user
 *
 * @since 3.0.0
 */
class UsernameAlreadyUsedException extends TranslatedException
{
    public function __construct(string $username)
    {
        parent::__construct(sprintf('Cannot save the user "%s", the username is already used', $username), 'user.cannotCreate.alreadyExists');
    }
}
