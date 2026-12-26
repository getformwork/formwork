<?php

namespace Formwork\Fields\Types;

use Formwork\Fields\Field;
use Formwork\Utils\Constraint;

/**
 * Field for boolean values
 *
 * @since 3.0.0
 */
class CheckboxField extends Field
{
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

        throw $this->invalidValue();
    }

    protected function defaults(): array
    {
        return [
            ...parent::defaults(),
            'default'   => false,
            'translate' => ['label', 'description', 'suggestion'],
        ];
    }
}
