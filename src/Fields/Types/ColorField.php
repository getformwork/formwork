<?php

namespace Formwork\Fields\Types;

use Formwork\Fields\Exceptions\ValidationException;
use Formwork\Fields\Field;
use Formwork\Utils\Constraint;

/**
 * Handles a color with a hexadecimal value
 *
 * @since 3.0.0
 */
class ColorField extends Field
{
    public function toValue(): string
    {
        return $this->stringValue();
    }

    protected function validateValue(mixed $value): ?string
    {
        if (Constraint::isEmpty($value)) {
            return null;
        }

        if (!is_string($value) || !Constraint::matchesRegex($value, '#[0-9A-Fa-f]{6}')) {
            throw new ValidationException(sprintf('Invalid value for field "%s" of type "%s"', $this->name(), $this->type()));
        }

        return strtolower($value);
    }
}
