<?php

namespace Formwork\Users\Events;

use Formwork\Events\Event;
use Formwork\Users\User;

/**
 * Dispatched after a user has been saved
 *
 * @since 2.5.0
 */
class UserAfterSaveEvent extends Event
{
    public function __construct(User $user)
    {
        parent::__construct('userAfterSave', ['user' => $user]);
    }

    /**
     * Get the saved user
     */
    public function user(): User
    {
        return $this->data['user'];
    }
}
