<?php

namespace Formwork\Users;

use Formwork\Translations\Translations;

/**
 * Represents a user role and the permissions it grants
 */
class Role
{
    public function __construct(
        protected string $id,
        protected string $title,
        protected Permissions $permissions,
        protected Translations $translations,
    ) {}

    /**
     * Get the role ID
     */
    public function id(): string
    {
        return $this->id;
    }

    /**
     * Get the role title
     */
    public function title(): string
    {
        return $this->translations->getCurrent()->interpolate($this->title);
    }

    /**
     * Get the role permissions
     */
    public function permissions(): Permissions
    {
        return $this->permissions;
    }
}
