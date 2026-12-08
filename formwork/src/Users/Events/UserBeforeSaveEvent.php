<?php

namespace Formwork\Users\Events;

use Formwork\Events\Event;
use Formwork\Users\User;

/**
 * @since 2.5.0
 */
class UserBeforeSaveEvent extends Event
{
    public function __construct(User $user)
    {
        parent::__construct('userBeforeSave', ['user' => $user]);
    }

    /**
     * Get the user being saved
     */
    public function user(): User
    {
        return $this->data['user'];
    }
}
