<?php

namespace Formwork\Fields\Types;

use Formwork\Fields\Exceptions\ValidationException;
use Formwork\Utils\Constraint;

/**
 * Field for email addresses
 *
 * @since 3.0.0
 */
class EmailField extends TextField
{
    protected function validateValue(mixed $value): string
    {
        if (Constraint::isEmpty($value)) {
            return '';
        }

        if (!is_string($value)) {
            throw $this->invalidValue();
        }

        if (!Constraint::isEmail($value)) {
            throw new ValidationException(sprintf('The value of field "%s" of type "%s" is not a valid e-mail address', $this->name(), $this->type()), 'invalidEmail');
        }

        return parent::validateValue($value);
    }
}
