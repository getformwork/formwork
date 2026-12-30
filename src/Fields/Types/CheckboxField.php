<?php

namespace Formwork\Fields\Types;

use Formwork\Fields\Exceptions\ValidationException;
use Formwork\Fields\Field;
use Formwork\Utils\Constraint;

/**
 * Handles a boolean value
 *
 * @since 3.0.0
 */
class CheckboxField extends Field
{
    public function __toString(): string
    {
        return $this->toValue() ? '✓' : '';
    }

    public function toValue(): bool
    {
        return $this->toComparable($this->value());
    }

    public function toComparable(mixed $value): bool
    {
        return Constraint::isTruthy($value);
    }

    protected function validateValue(mixed $value): bool
    {
        if (Constraint::isTruthy($value)) {
            return true;
        }

        if ($value === null || Constraint::isFalsy($value)) {
            return false;
        }

        throw new ValidationException(sprintf('Invalid value for field "%s" of type "%s"', $this->name(), $this->type()));
    }

    protected function defaults(): array
    {
        return [
            ...parent::defaults(),
            'default' => false,
        ];
    }
}
