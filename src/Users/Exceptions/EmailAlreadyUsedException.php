<?php

namespace Formwork\Users\Exceptions;

use Formwork\Translations\Exceptions\TranslatedException;

/**
 * Thrown when the email of a user belongs to another one
 *
 * @since 3.0.0
 */
class EmailAlreadyUsedException extends TranslatedException
{
    public function __construct(string $username)
    {
        parent::__construct(sprintf('Cannot change the email of the user "%s", the address is already used', $username), 'user.cannotChangeEmail.alreadyUsed');
    }
}
