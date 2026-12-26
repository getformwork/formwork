<?php

namespace Formwork\Fields\Types;

use Formwork\Fields\Field;
use Formwork\Utils\Arr;
use Formwork\Utils\Constraint;

/**
 * Handles the selection of an option from a list
 *
 * @since 3.0.0
 */
class SelectField extends Field
{
    /**
     * Get the field dropdown options
     *
     * @return array<array-key, mixed>
     */
    public function options(): array
    {
        return Arr::from($this->get('options', []));
    }

    public function toValue(): int|float|string
    {
        return $this->toComparable($this->value());
    }

    public function toComparable(mixed $value): int|float|string
    {
        return match (true) {
            is_numeric($value) => $value + 0,
            is_string($value)  => $value,
            default            => '',
        };
    }

    protected function validateValue(mixed $value): int|float|string
    {
        if (Constraint::isEmpty($value)) {
            return '';
        }

        // Ensure the value is a valid key in the options array
        if ((!is_string($value) && !is_int($value)) || !array_key_exists($value, $this->options())) {
            throw $this->invalidValue();
        }

        // This reliably casts numeric values to int or float
        return is_numeric($value) ? $value + 0 : $value;
    }

    protected function defaults(): array
    {
        return [
            ...parent::defaults(),
            'default'   => '',
            'translate' => ['label', 'description', 'suggestion', 'options'],
        ];
    }
}
