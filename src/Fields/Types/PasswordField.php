<?php

namespace Formwork\Fields\Types;

use Formwork\Utils\Constraint;

/**
 * Handles a password, whose value is hidden while typing
 *
 * @since 3.0.0
 */
class PasswordField extends TextField
{
    /**
     * Return whether to ignore empty values when setting the field value
     *
     * This is useful for password fields, where you don't want to overwrite the existing password with an empty value if the user doesn't enter a new password.
     */
    public function ignoreEmpty(): bool
    {
        return $this->is('ignoreEmpty');
    }

    protected function normalizeValue(mixed $value): mixed
    {
        if ($this->ignoreEmpty() && Constraint::isEmpty($value)) {
            return $this->value();
        }

        return $value;
    }
}
