<?php

namespace Formwork\Fields\Values;

use Formwork\Translations\Translations;
use Formwork\Utils\Date;
use Formwork\Utils\Str;
use InvalidArgumentException;
use Stringable;

/**
 * Represents the value of a date field and formats it
 *
 * @since 3.0.0
 */
final readonly class DateValue implements Stringable
{
    public function __construct(
        private ?int $timestamp,
        private Translations $translations,
    ) {}

    /**
     * Return the date as `YYYY-MM-DD`, or an empty string if there is no date
     */
    public function __toString(): string
    {
        return $this->format();
    }

    /**
     * Return whether there is no date
     */
    public function isEmpty(): bool
    {
        return $this->timestamp === null;
    }

    /**
     * Return the date formatted as a string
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

        return $this->timestamp === null ? '' : Date::formatTimestamp($this->timestamp, $format, $this->translations->getCurrent());
    }

    /**
     * Return the date as a timestamp
     */
    public function toTimestamp(): ?int
    {
        return $this->timestamp;
    }

    /**
     * Return the distance between the date and the current time as a human-readable translated string
     */
    public function toTimeDistance(): string
    {
        return $this->timestamp === null ? '' : Date::formatTimestampAsDistance($this->timestamp, $this->translations->getCurrent());
    }

    /**
     * Return the date in [ISO 8601](https://en.wikipedia.org/wiki/ISO_8601) format
     *
     * The seconds are removed if they are zero
     */
    public function toDateTimeString(): string
    {
        return Str::removeEnd($this->format('YYYY-MM-DD[T]hh:mm:ss'), ':00');
    }
}
