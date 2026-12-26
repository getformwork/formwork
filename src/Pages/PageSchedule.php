<?php

namespace Formwork\Pages;

use Formwork\Utils\Constraint;
use Formwork\Utils\Date;
use InvalidArgumentException;

/**
 * Determines when a page is published from its publish and unpublish dates
 *
 * @internal
 *
 * @since 3.0.0
 */
final readonly class PageSchedule
{
    /**
     * Time after which the page is published, if any
     */
    private ?int $publishTime;

    /**
     * Time from which the page is no longer published, if any
     */
    private ?int $unpublishTime;

    /**
     * Whether both dates can be read. Otherwise the page is not published, to avoid exposing it unintentionally
     */
    private bool $isValid;

    /**
     * @param list<string> $formats Formats the dates can be written in
     */
    public function __construct(mixed $publishDate, mixed $unpublishDate, array $formats)
    {
        $isValid = true;

        try {
            $publishTime = $this->parse($publishDate, $formats);
            $unpublishTime = $this->parse($unpublishDate, $formats);
        } catch (InvalidArgumentException) {
            $isValid = false;
        }

        $this->publishTime = $publishTime ?? null;
        $this->unpublishTime = $unpublishTime ?? null;
        $this->isValid = $isValid;
    }

    /**
     * Get the timestamp of the publish date, or `null` if it is missing or cannot be read
     */
    public function publishTime(): ?int
    {
        return $this->publishTime;
    }

    /**
     * Return whether the page is published at the given time
     */
    public function isPublished(int $time): bool
    {
        return $this->isValid
            && ($this->publishTime === null || $this->publishTime < $time)
            && ($this->unpublishTime === null || $this->unpublishTime > $time);
    }

    /**
     * Return whether the dates still have an effect on the page after the given time
     */
    public function isNeeded(int $time): bool
    {
        return !$this->isPublished($time) || $this->unpublishTime !== null;
    }

    /**
     * Get the first time after the given one from which the page is published or no longer published, if any
     */
    public function nextChange(int $time): ?int
    {
        if (!$this->isValid) {
            return null;
        }

        $changes = array_filter(
            [$this->publishTime !== null ? $this->publishTime + 1 : null, $this->unpublishTime],
            static fn(?int $change): bool => $change !== null && $change > $time,
        );

        return $changes !== [] ? min($changes) : null;
    }

    /**
     * @param list<string> $formats
     *
     * @throws InvalidArgumentException If the date cannot be read
     */
    private function parse(mixed $date, array $formats): ?int
    {
        return match (true) {
            Constraint::isEmpty($date) => null,
            // YAML parses unquoted dates as timestamps
            is_int($date)    => $date,
            is_string($date) => Date::toTimestamp($date, $formats),
            default          => throw new InvalidArgumentException('Invalid date'),
        };
    }
}
