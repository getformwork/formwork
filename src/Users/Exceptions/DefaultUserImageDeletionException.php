<?php

namespace Formwork\Users\Exceptions;

use Formwork\Translations\Exceptions\TranslatedException;

/**
 * Thrown when trying to delete the default user image
 *
 * @since 3.0.0
 */
class DefaultUserImageDeletionException extends TranslatedException
{
    public function __construct()
    {
        parent::__construct('Cannot delete default user image', 'user.image.cannotDelete.defaultImage');
    }
}
