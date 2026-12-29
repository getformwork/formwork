<?php

namespace Formwork\Pages\Status;

use Formwork\Config\Config;
use Formwork\Pages\Page;
use InvalidArgumentException;

/**
 * Holds the statuses available for the pages and determines which pages are published
 *
 * @since 3.0.0
 */
final class PageStatuses
{
    /**
     * Statuses whose behavior is defined by `isPublished()`
     */
    private const array DEFAULT_STATUSES = [Page::PAGE_STATUS_DRAFT, Page::PAGE_STATUS_PUBLISHED, Page::PAGE_STATUS_SCHEDULED];

    /**
     * Statuses added to the default ones, by name
     *
     * @var array<string, PageStatusInterface>
     */
    private array $statuses = [];

    public function __construct(
        private readonly Config $config,
    ) {}

    /**
     * Add a status, replacing the one with the same name if already added
     *
     * @throws InvalidArgumentException If the status has the name of a default one
     */
    public function add(PageStatusInterface $pageStatus): void
    {
        if (in_array($pageStatus->name(), self::DEFAULT_STATUSES, true)) {
            throw new InvalidArgumentException(sprintf('Cannot replace the default page status "%s"', $pageStatus->name()));
        }

        $this->statuses[$pageStatus->name()] = $pageStatus;
    }

    /**
     * Get an added status by name, or `null` if it is a default one or it does not exist
     */
    public function get(string $name): ?PageStatusInterface
    {
        return $this->statuses[$name] ?? null;
    }

    /**
     * Check if a page with the given status and schedule is published at the moment
     *
     * Pages with an unknown status are not published, e.g. if the plugin which added it has been removed
     *
     * @internal
     */
    public function isPublished(mixed $status, PageSchedule $pageSchedule): bool
    {
        return match ($status) {
            Page::PAGE_STATUS_DRAFT     => false,
            Page::PAGE_STATUS_PUBLISHED => true,
            Page::PAGE_STATUS_SCHEDULED => $pageSchedule->isPublished(time()),
            default                     => is_string($status) && ($this->get($status)?->isPublished() ?? false),
        };
    }

    /**
     * Get the schedule of a page with the given dates
     *
     * @internal
     */
    public function schedule(mixed $publishDate, mixed $unpublishDate): PageSchedule
    {
        return new PageSchedule($publishDate, $unpublishDate, [
            $this->config->getString('system.date.dateFormat'),
            $this->config->getString('system.date.datetimeFormat'),
        ]);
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
