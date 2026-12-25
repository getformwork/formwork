<?php

namespace Formwork\Fields\Types;

use Formwork\Fields\Field;
use Formwork\Utils\Constraint;

/**
 * @since 3.0.0
 */
class TogglegroupField extends Field
{
    /**
     * Return the field options
     *
     * @return array<array-key, mixed>
     */
    public function options(): array
    {
        return $this->get('options', []);
    }

    protected function validateValue(mixed $value): mixed
    {
        if (Constraint::isEmpty($value)) {
            return $value;
        }

        // Booleans correspond to the integer keys of the options, e.g. `1` and `0`
        $key = is_bool($value) ? (int) $value : $value;

        // Ensure the value is a valid key in the options array
        if ((!is_string($key) && !is_int($key)) || !array_key_exists($key, $this->options())) {
            throw $this->invalidValue();
        }

        if (Constraint::isTruthy($value)) {
            return true;
        }

        if (Constraint::isFalsy($value)) {
            return false;
        }

        // This reliably casts numeric values to int or float
        return is_numeric($value) ? $value + 0 : $value;
    }

    protected function defaults(): array
    {
        return [
            ...parent::defaults(),
            'translate' => ['label', 'description', 'suggestion', 'options'],
        ];
    }
}
