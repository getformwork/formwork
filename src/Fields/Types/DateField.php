<?php

namespace Formwork\Fields\Types;

use Formwork\Config\Config;
use Formwork\Fields\Exceptions\ValidationException;
use Formwork\Fields\Field;
use Formwork\Fields\FieldCollection;
use Formwork\Translations\Translations;
use Formwork\Utils\Constraint;
use Formwork\Utils\Date;
use Formwork\Utils\Str;
use InvalidArgumentException;

/**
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
        return $this->format();
    }

    /**
     * Return whether the field has a time component
     */
    public function hasTime(): bool
    {
        return $this->is('time', true);
    }

    /**
     * Return the field value formatted as a date string
     *
     * By default the date is formatted using the `YYYY-MM-DD` format.
     * This is at the same time human-readable and comparable when sorting.
     *
     * @param string $format the format to use for the date string
     * @param string $type   the type of format to use, either `pattern` or `date`
     */
    public function format(string $format = 'YYYY-MM-DD', string $type = 'pattern'): string
    {
        $format = match (strtolower($type)) {
            'pattern' => Date::patternToFormat($format),
            'date'    => $format,
            default   => throw new InvalidArgumentException('Invalid date format type'),
        };

        return ($timestamp = $this->toTimestamp()) === null ? '' : Date::formatTimestamp($timestamp, $format, $this->translations->getCurrent());
    }

    /**
     * Return the field value as a timestamp
     */
    public function toTimestamp(): ?int
    {
        if ($this->isEmpty()) {
            return null;
        }

        $value = $this->value();

        // YAML parses unquoted dates as timestamps
        return is_int($value) ? $value : Date::toTimestamp($value, $this->inputFormats());
    }

    /**
     * Return the field value as a time distance string
     *
     * The string is formatted as a human-readable translated string representing
     * the distance between the field value and the current time.
     */
    public function toTimeDistance(): string
    {
        return ($timestamp = $this->toTimestamp()) === null ? '' : Date::formatTimestampAsDistance($timestamp, $this->translations->getCurrent());
    }

    /**
     * Return the field value as a date string in [ISO 8601](https://en.wikipedia.org/wiki/ISO_8601) format
     *
     * The time part is removed if the field does not have a time component.
     */
    public function toDateTimeString(): string
    {
        return Str::removeEnd($this->format('YYYY-MM-DD[T]hh:mm:ss'), ':00');
    }

    public function return(): static
    {
        return $this;
    }

    protected function validateValue(mixed $value): ?string
    {
        if (Constraint::isEmpty($value)) {
            return null;
        }

        $format = $this->hasTime() ? 'Y-m-d H:i:s' : 'Y-m-d';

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

    protected function defaults(): array
    {
        return [
            ...parent::defaults(),
            'translate' => ['label', 'description', 'suggestion', 'placeholder'],
        ];
    }
}
