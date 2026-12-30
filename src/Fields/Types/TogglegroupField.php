<?php

namespace Formwork\Fields\Types;

use Formwork\Fields\Exceptions\ValidationException;
use Formwork\Fields\Field;
use Formwork\Utils\Constraint;

/**
 * Handles the selection of an option from a group of buttons
 *
 * @since 3.0.0
 */
class TogglegroupField extends Field
{
    public function __toString(): string
    {
        $option = $this->options()[$this->toComparable($this->value()) ?? ''] ?? '';

        return (string) (is_array($option) ? $option['label'] ?? '' : $option);
    }

    /**
     * Get the field options
     *
     * @return array<array-key, mixed>
     */
    public function options(): array
    {
        return $this->get('options', []);
    }

    /**
     * Get the key of the selected option, which is a boolean if the options are only `1` and `0`
     */
    public function toValue(): bool|int|string|null
    {
        return $this->castKey($this->toComparable($this->value()));
    }

    public function toComparable(mixed $value): int|string|null
    {
        if (is_bool($value)) {
            return (int) $value;
        }

        return is_scalar($value) && $value !== '' ? array_key_first([(string) $value => true]) : null;
    }

    protected function validateValue(mixed $value): mixed
    {
        if (Constraint::isEmpty($value)) {
            return $value;
        }

        $key = $this->toComparable($value);

        if ($key === null || !array_key_exists($key, $this->options())) {
            throw new ValidationException(sprintf('Invalid value for field "%s" of type "%s"', $this->name(), $this->type()));
        }

        return $this->castKey($key);
    }

    /**
     * Cast the key of an option to a boolean if the only options are `1` and `0`
     */
    private function castKey(int|string|null $key): bool|int|string|null
    {
        return in_array($key, [0, 1], true) && array_diff(array_keys($this->options()), [0, 1]) === [] ? (bool) $key : $key;
    }
}
