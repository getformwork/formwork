<?php

namespace Formwork\Fields\Types\Traits;

use Formwork\Fields\Exceptions\ValidationException;

/**
 * Validates the minimum and maximum length of the value of a field
 *
 * @since 3.0.0
 */
trait LengthLimits
{
    /**
     * Return the minimum allowed length for the field
     *
     * If not set, no minimum length is enforced
     */
    public function minLength(): ?int
    {
        return $this->get('minLength');
    }

    /**
     * Return the maximum allowed length for the field
     *
     * If not set, no maximum length is enforced
     */
    public function maxLength(): ?int
    {
        return $this->get('maxLength');
    }

    /**
     * Validate the length of a value
     *
     * @throws ValidationException If the value is too short or too long
     */
    protected function validateLength(string $value): void
    {
        if ($this->has('minLength') && mb_strlen($value) < $this->minLength()) {
            throw new ValidationException(sprintf('The minimum allowed length for field "%s" of type "%s" is %d', $this->name(), $this->type(), $this->minLength()), 'valueTooShort', ['minLength' => $this->minLength()]);
        }

        if ($this->has('maxLength') && mb_strlen($value) > $this->maxLength()) {
            throw new ValidationException(sprintf('The maximum allowed length for field "%s" of type "%s" is %d', $this->name(), $this->type(), $this->maxLength()), 'valueTooLong', ['maxLength' => $this->maxLength()]);
        }
    }
}
