<?php

namespace Formwork\Fields\Types;

use Formwork\Fields\Field;
use Formwork\Utils\Constraint;

/**
 * Handles the selection of an option from a group of buttons
 *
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

    public function toValue(): bool|int|float|string|null
    {
        return $this->toComparable($this->value());
    }

    public function toComparable(mixed $value): bool|int|float|string|null
    {
        return is_scalar($value) && $value !== '' ? $this->castOption($value) : null;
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

        return $this->castOption($value);
    }

    protected function defaults(): array
    {
        return [
            ...parent::defaults(),
            'translate' => ['label', 'description', 'suggestion', 'options'],
        ];
    }

    /**
     * Cast the key of an option to boolean or number if possible
     */
    private function castOption(bool|int|float|string $value): bool|int|float|string
    {
        return match (true) {
            Constraint::isTruthy($value) => true,
            Constraint::isFalsy($value)  => false,
            // This reliably casts numeric values to int or float
            is_numeric($value) => $value + 0,
            default            => $value,
        };
    }
}
