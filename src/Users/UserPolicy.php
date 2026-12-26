<?php

namespace Formwork\Users;

/**
 * Determines what the users can do on the accounts, in addition to the permissions of their role
 *
 * @since 3.0.0
 */
final class UserPolicy
{
    /**
     * Return whether an account can be deleted by the given user
     */
    public function canDelete(User $user, User $by): bool
    {
        return $by->isAdmin() && !$this->isSame($user, $by);
    }

    /**
     * Return whether an account can be edited by the given user
     */
    public function canEdit(User $user, User $by): bool
    {
        return $by->isAdmin() || $this->isSame($user, $by);
    }

    /**
     * Return whether the password of an account can be changed by the given user
     */
    public function canChangePassword(User $user, User $by): bool
    {
        return $this->isSame($user, $by);
    }

    /**
     * Return whether the role of an account can be changed by the given user
     */
    public function canChangeRole(User $user, User $by): bool
    {
        return $by->isAdmin() && !$this->isSame($user, $by);
    }

    private function isSame(User $user, User $by): bool
    {
        return $user->username() === $by->username();
    }
}
