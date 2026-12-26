<?php

namespace Formwork\Fields\Types;

use Formwork\Fields\Exceptions\ValidationException;
use Formwork\Fields\Field;
use Formwork\Fields\Types\Traits\LengthLimits;
use Formwork\Utils\Constraint;

/**
 * Field for a single line of text
 *
 * @since 3.0.0
 */
class TextField extends Field
{
    use LengthLimits;

    /**
     * Return the regular expression that the field value must match
     *
     * If not set, no pattern validation is performed
     */
    public function pattern(): ?string
    {
        return $this->get('pattern');
    }

    /**
     * Return the autocomplete attribute for the field
     *
     * This is used to specify the type of data that the field represents,
     * which can help browsers to provide better autocomplete suggestions.
     * If not set, no autocomplete attribute is added.
     */
    public function autocomplete(): ?string
    {
        return $this->get('autocomplete');
    }

    public function toValue(): string
    {
        return $this->stringValue();
    }

    public function toComparable(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    protected function validateValue(mixed $value): string
    {
        if (Constraint::isEmpty($value)) {
            return '';
        }

        if (!is_string($value) && !is_numeric($value)) {
            throw $this->invalidValue();
        }

        $value = (string) $value;

        $this->validateLength($value);

        if (($pattern = $this->pattern()) !== null && !Constraint::matchesRegex($value, $pattern)) {
            throw new ValidationException(sprintf('The value of field "%s" of type "%s" does not match the required pattern', $this->name(), $this->type()), 'patternMismatch', ['pattern' => $pattern]);
        }

        return $value;
    }

    protected function defaults(): array
    {
        return [
            ...parent::defaults(),
            'default'   => '',
            'translate' => ['label', 'description', 'suggestion', 'placeholder'],
        ];
    }
}
