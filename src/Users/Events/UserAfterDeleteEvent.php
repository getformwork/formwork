<?php

namespace Formwork\Users\Events;

use Formwork\Events\Event;
use Formwork\Users\User;

/**
 * Dispatched after a user has been deleted
 *
 * @since 2.5.0
 */
class UserAfterDeleteEvent extends Event
{
    public function __construct(User $user)
    {
        parent::__construct('userAfterDelete', ['user' => $user]);
    }

    /**
     * Get the deleted user
     */
    public function user(): User
    {
        return $this->data['user'];
    }
}
