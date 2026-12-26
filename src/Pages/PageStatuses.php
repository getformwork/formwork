<?php

namespace Formwork\Pages;

use InvalidArgumentException;

/**
 * Holds the statuses available for the pages
 *
 * @since 3.0.0
 */
final class PageStatuses
{
    /**
     * Statuses whose behavior is defined by `Page::isPublished()`
     */
    private const array DEFAULT_STATUSES = [Page::PAGE_STATUS_DRAFT, Page::PAGE_STATUS_PUBLISHED, Page::PAGE_STATUS_SCHEDULED];

    /**
     * Statuses added to the default ones, by name
     *
     * @var array<string, PageStatus>
     */
    private array $statuses = [];

    /**
     * Add a status, replacing the one with the same name if already added
     *
     * @throws InvalidArgumentException If the status has the name of a default one
     */
    public function add(PageStatus $pageStatus): void
    {
        if ($this->isDefault($pageStatus->name())) {
            throw new InvalidArgumentException(sprintf('Cannot replace the default page status "%s"', $pageStatus->name()));
        }

        $this->statuses[$pageStatus->name()] = $pageStatus;
    }

    /**
     * Get an added status by name, or `null` if it is a default one or it does not exist
     */
    public function get(string $name): ?PageStatus
    {
        return $this->statuses[$name] ?? null;
    }

    /**
     * Return whether a status is a default one
     */
    public function isDefault(string $name): bool
    {
        return in_array($name, self::DEFAULT_STATUSES, true);
    }

    /**
     * Get the names of all the statuses, including the default ones
     *
     * @return list<string>
     */
    public function names(): array
    {
        return [...self::DEFAULT_STATUSES, ...array_keys($this->statuses)];
    }
}
