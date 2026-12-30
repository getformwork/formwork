<?php

namespace Formwork\Fields\Types;

use Formwork\Fields\Exceptions\ValidationException;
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
    public function __toString(): string
    {
        $option = $this->options()[$this->toComparable($this->value())] ?? '';

        return (string) (is_array($option) ? $option['label'] ?? '' : $option);
    }

    /**
     * Get the field dropdown options
     *
     * @return array<array-key, mixed>
     */
    public function options(): array
    {
        return Arr::from($this->get('options', []));
    }

    public function toValue(): int|string
    {
        return $this->toComparable($this->value());
    }

    /**
     * Convert a value to the key of its option, which is a number only if it is an integer, unlike `1.5` or `00100`
     */
    public function toComparable(mixed $value): int|string
    {
        return is_string($value) || is_int($value) || is_float($value) ? array_key_first([(string) $value => true]) : '';
    }

    protected function validateValue(mixed $value): int|string
    {
        if (Constraint::isEmpty($value)) {
            return '';
        }

        $key = $this->toComparable($value);

        if ($key === '' || !array_key_exists($key, $this->options())) {
            throw new ValidationException(sprintf('Invalid value for field "%s" of type "%s"', $this->name(), $this->type()));
        }

        return $key;
    }

    protected function defaults(): array
    {
        return [
            ...parent::defaults(),
            'default' => '',
        ];
    }
}
