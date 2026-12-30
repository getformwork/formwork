<?php

namespace Formwork\Fields\Types;

use Formwork\Fields\Exceptions\ValidationException;
use Formwork\Fields\Field;
use Formwork\Fields\Types\Traits\LengthLimits;
use Formwork\Utils\Constraint;
use Stringable;

/**
 * Handles a plain text of multiple lines
 *
 * @since 3.0.0
 */
class TextareaField extends Field
{
    use LengthLimits;

    /**
     * Get the rows displayed by default in the textarea
     *
     * If not set, the default is 5 rows
     */
    public function rows(): int
    {
        return $this->get('rows', 5);
    }

    /**
     * Check if the entered text can be autocompleted by the browser
     *
     * By default, autocomplete is `false`, meaning that the browser will not suggest previously entered values
     */
    public function autocomplete(): bool
    {
        return $this->is('autocomplete');
    }

    /**
     * Check if the field should be spellchecked by the browser
     *
     * By default, spellcheck is `true`, meaning that the browser will check the spelling of the entered text
     */
    public function spellcheck(): bool
    {
        return $this->is('spellcheck', true);
    }

    public function toValue(): string|Stringable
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
            throw new ValidationException(sprintf('Invalid value for field "%s" of type "%s"', $this->name(), $this->type()));
        }

        $value = (string) $value;

        $this->validateLength($value);

        return str_replace("\r\n", "\n", $value);
    }

    protected function defaults(): array
    {
        return [
            ...parent::defaults(),
            'default' => '',
        ];
    }
}
