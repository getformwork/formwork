<?php

namespace Formwork\Pages;

use Formwork\Config\Config;
use Formwork\Schemes\Scheme;
use Formwork\Utils\Arr;
use Formwork\Utils\Constraint;

/**
 * Meaning of the frontmatter of the pages, such as their status and the dates it depends on
 *
 * @internal
 *
 * @since 3.0.0
 */
final readonly class PageFrontmatter
{
    public function __construct(
        private Config $config,
    ) {}

    /**
     * Get the frontmatter of a content file, with the keys used before Formwork 3.0 replaced by the current ones
     *
     * It always has a status. When this is missing it depends on `published` and on the dates as it did before, so that
     * no draft or scheduled page is published by mistake
     *
     * @return array<string, mixed>
     */
    public function read(ContentFile $contentFile, ?Scheme $scheme): array
    {
        $frontmatter = $contentFile->frontmatter();

        if (array_key_exists('canonicalRoute', $frontmatter) && !array_key_exists('routes', $frontmatter)) {
            $frontmatter = $this->replaceKey($frontmatter, 'canonicalRoute', 'routes', ['canonical' => $frontmatter['canonicalRoute']]);
        }

        if (array_key_exists('status', $frontmatter)) {
            return $frontmatter;
        }

        $published = array_key_exists('published', $frontmatter)
            ? $frontmatter['published'] ?? false
            : $scheme?->defaultValues()['published'] ?? null;

        $status = match (true) {
            $published === null              => ($scheme === null ? [] : Page::defaultValuesFor($scheme))['status'] ?? Page::PAGE_STATUS_PUBLISHED,
            Constraint::isTruthy($published) => Page::PAGE_STATUS_PUBLISHED,
            default                          => Page::PAGE_STATUS_DRAFT,
        };

        if (
            $status === Page::PAGE_STATUS_PUBLISHED
            && $this->schedule($frontmatter['publishDate'] ?? null, $frontmatter['unpublishDate'] ?? null)->isNeeded(time())
        ) {
            $status = Page::PAGE_STATUS_SCHEDULED;
        }

        return array_key_exists('published', $frontmatter)
            ? $this->replaceKey($frontmatter, 'published', 'status', $status)
            : $frontmatter + ['status' => $status];
    }

    /**
     * Get the schedule of a page with the given dates
     */
    public function schedule(mixed $publishDate, mixed $unpublishDate): PageSchedule
    {
        return new PageSchedule($publishDate, $unpublishDate, $this->dateFormats());
    }

    /**
     * Get the formats dates can be written in
     *
     * @return list<string>
     */
    public function dateFormats(): array
    {
        return [
            $this->config->getString('system.date.dateFormat'),
            $this->config->getString('system.date.datetimeFormat'),
        ];
    }

    /**
     * Replace a key of an array, leaving it in the same position
     *
     * @param array<string, mixed> $array
     *
     * @return array<string, mixed>
     */
    private function replaceKey(array $array, string $key, string $newKey, mixed $value): array
    {
        $keys = Arr::map(array_keys($array), static fn(string $name): string => $name === $key ? $newKey : $name);

        return array_combine($keys, [...$array, $key => $value]);
    }
}
