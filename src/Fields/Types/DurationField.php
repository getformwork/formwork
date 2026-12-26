<?php

namespace Formwork\Fields\Types;

use Formwork\Fields\Exceptions\ValidationException;

/**
 * Handles a duration, stored as a number in the given unit
 *
 * @since 3.0.0
 */
class DurationField extends NumberField
{
    /**
     * Allowed units
     *
     * @var list<string>
     */
    protected const array UNITS = ['seconds', 'minutes', 'hours', 'days', 'weeks', 'months', 'years'];

    /**
     * Return the unit of the duration field
     *
     * This can be `seconds`, `minutes`, `hours`, `days`, `weeks`, `months`, or `years`.
     *
     * The default is `seconds`.
     */
    public function unit(): string
    {
        return $this->get('unit', 'seconds');
    }

    /**
     * Return the intervals that can be used to display the duration in a more human-readable format
     *
     * The default is `['days', 'hours', 'minutes', 'seconds']`.
     *
     * @return list<string>
     */
    public function intervals(): array
    {
        return $this->get('intervals', ['days', 'hours', 'minutes', 'seconds']);
    }

    protected function validateValue(mixed $value): int|float|null
    {
        $value = parent::validateValue($value);

        if ($value !== null && !in_array($this->unit(), self::UNITS, true)) {
            throw new ValidationException(sprintf('Invalid unit for field "%s" of type "%s"', $this->name(), $this->type()));
        }

        return $value;
    }

    protected function defaults(): array
    {
        return [
            ...parent::defaults(),
            'translate' => ['label', 'description', 'suggestion'],
        ];
    }
}
