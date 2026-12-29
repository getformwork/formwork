<?php

namespace Formwork\Users\Events;

use Formwork\Events\Event;
use Formwork\Users\User;

/**
 * Dispatched before a user is deleted
 *
 * @since 2.5.0
 */
class UserBeforeDeleteEvent extends Event
{
    public function __construct(User $user)
    {
        parent::__construct('userBeforeDelete', ['user' => $user]);
    }

    /**
     * Get the user being deleted
     */
    public function user(): User
    {
        return $this->data['user'];
    }
}
