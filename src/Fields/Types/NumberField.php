<?php

namespace Formwork\Fields\Types;

use Formwork\Fields\Exceptions\ValidationException;
use Formwork\Fields\Field;
use Formwork\Utils\Constraint;

/**
 * Handles an integer or decimal value, with optional limits and step
 *
 * @since 3.0.0
 */
class NumberField extends Field
{
    /**
     * Return the minimum allowed value for the field
     *
     * If not set, no minimum value is enforced
     */
    public function min(): int|float|null
    {
        return $this->get('min');
    }

    /**
     * Return the maximum allowed value for the field
     *
     * If not set, no maximum value is enforced
     */
    public function max(): int|float|null
    {
        return $this->get('max');
    }

    /**
     * Return the step value for the field
     *
     * If not set, no step value is enforced. Like in browsers, steps that are not positive numbers fall back to 1
     */
    public function step(): int|float|null
    {
        $step = $this->get('step');

        if ($step === null) {
            return null;
        }

        return is_numeric($step) && $step > 0 ? $step + 0 : 1;
    }

    public function toValue(): int|float|null
    {
        return $this->toComparable($this->value());
    }

    public function toComparable(mixed $value): int|float|null
    {
        return is_numeric($value) ? $value + 0 : null;
    }

    protected function validateValue(mixed $value): int|float|null
    {
        if (Constraint::isEmpty($value)) {
            return null;
        }

        if (!is_numeric($value)) {
            throw $this->invalidValue();
        }

        // This reliably casts numeric values to int or float
        $value += 0;

        if ($this->has('min') && $value < $this->min()) {
            throw new ValidationException(sprintf('The value of field "%s" of type "%s" must be greater than or equal to %s', $this->name(), $this->type(), $this->min()), 'valueTooSmall', ['min' => $this->min()]);
        }

        if ($this->has('max') && $value > $this->max()) {
            throw new ValidationException(sprintf('The value of field "%s" of type "%s" must be less than or equal to %s', $this->name(), $this->type(), $this->max()), 'valueTooLarge', ['max' => $this->max()]);
        }

        if (($step = $this->step()) !== null) {
            // The value must be an integral number of steps from the minimum, tolerating the errors of floating point arithmetic
            $steps = ($value - ($this->min() ?? 0)) / $step;

            if (abs($steps - round($steps)) > 2 ** -24) {
                throw new ValidationException(sprintf('The value of field "%s" of type "%s" is not an integral multiple of the step value %s', $this->name(), $this->type(), $step), 'stepMismatch', ['step' => $step]);
            }
        }

        return $value;
    }

    protected function defaults(): array
    {
        return [
            ...parent::defaults(),
            'translate' => ['label', 'description', 'suggestion', 'placeholder'],
        ];
    }
}
