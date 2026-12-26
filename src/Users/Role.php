<?php

namespace Formwork\Users;

use Formwork\Translations\Translations;
use Formwork\Utils\Str;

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
        return Str::interpolate($this->title, fn($key) => $this->translations->getCurrent()->translate($key));
    }

    /**
     * Get the role permissions
     */
    public function permissions(): Permissions
    {
        return $this->permissions;
    }
}
