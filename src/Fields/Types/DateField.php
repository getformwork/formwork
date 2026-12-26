<?php

namespace Formwork\Fields\Types;

use Formwork\Config\Config;
use Formwork\Fields\Exceptions\ValidationException;
use Formwork\Fields\Field;
use Formwork\Fields\FieldCollection;
use Formwork\Fields\Values\DateValue;
use Formwork\Translations\Translations;
use Formwork\Utils\Constraint;
use Formwork\Utils\Date;
use Formwork\Utils\Str;
use InvalidArgumentException;

/**
 * Handles a date, or a date with its time
 *
 * @since 3.0.0
 */
class DateField extends Field
{
    public function __construct(
        string $name,
        array $data,
        ?FieldCollection $parentFieldCollection,
        protected Config $config,
        Translations $translations,
    ) {
        $this->setTranslations($translations);

        parent::__construct($name, $data, $parentFieldCollection);
    }

    public function __toString(): string
    {
        return (string) $this->toValue();
    }

    /**
     * Return whether the field has a time component
     */
    public function hasTime(): bool
    {
        return $this->is('time', true);
    }

    public function toValue(): DateValue
    {
        return new DateValue($this->toComparable($this->value()), $this->translations);
    }

    /**
     * Dates are compared as timestamps, which are `null` if the value is empty or not valid
     */
    public function toComparable(mixed $value): ?int
    {
        // YAML parses unquoted dates as timestamps
        if (is_int($value)) {
            return $value;
        }

        if (!is_string($value) || $value === '') {
            return null;
        }

        try {
            return Date::toTimestamp($value, $this->inputFormats());
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    protected function normalizeValue(mixed $value): mixed
    {
        return $value instanceof DateValue
            ? ($value->isEmpty() ? null : $value->format($this->storageFormat(), 'date'))
            : $value;
    }

    protected function validateValue(mixed $value): ?string
    {
        if (Constraint::isEmpty($value)) {
            return null;
        }

        $format = $this->storageFormat();

        // YAML parses unquoted dates as timestamps
        if (is_int($value)) {
            return date($format, $value);
        }

        if (!is_string($value)) {
            throw $this->invalidValue();
        }

        try {
            return date($format, Date::toTimestamp($value, $this->inputFormats()));
        } catch (InvalidArgumentException $e) {
            throw new ValidationException(sprintf('Invalid value for field "%s" of type "%s":%s', $this->name(), $this->type(), Str::after($e->getMessage(), ':')), null, [], $e->getCode(), $e);
        }
    }

    /**
     * Return the formats accepted for the field value
     *
     * @return list<string>
     */
    protected function inputFormats(): array
    {
        return [
            $this->config->getString('system.date.dateFormat'),
            $this->config->getString('system.date.datetimeFormat'),
        ];
    }

    /**
     * Return the format used to save dates
     */
    protected function storageFormat(): string
    {
        return $this->hasTime() ? 'Y-m-d H:i:s' : 'Y-m-d';
    }

    protected function defaults(): array
    {
        return [
            ...parent::defaults(),
            'translate' => ['label', 'description', 'suggestion', 'placeholder'],
        ];
    }
}
