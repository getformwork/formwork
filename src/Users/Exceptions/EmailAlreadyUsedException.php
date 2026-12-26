<?php

namespace Formwork\Users\Exceptions;

use Formwork\Translations\Exceptions\TranslatedException;

/**
 * @since 3.0.0
 */
class EmailAlreadyUsedException extends TranslatedException
{
    public function __construct(string $username)
    {
        parent::__construct(sprintf('Cannot change the email of the user "%s", the address is already used', $username), 'user.cannotChangeEmail.alreadyUsed');
    }
}
